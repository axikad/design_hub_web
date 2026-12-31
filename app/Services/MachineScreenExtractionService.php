<?php

namespace App\Services;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use RuntimeException;

class MachineScreenExtractionService
{
    public function __construct(
        private readonly GoogleCloudAccessTokenService $accessTokens,
        private readonly GeminiImagePreprocessor $preprocessor,
    ) {}

    public function enabled(): bool
    {
        return (bool) config('designhub.machine_screen_extraction.enabled')
            && filled(config('designhub.machine_screen_extraction.project_id'))
            && filled(config('designhub.image_matching.gemini.credentials'));
    }

    /** @return array{model: string, extraction: array<string, mixed>, rawResponse: array<string, mixed>} */
    public function extract(string $contents, string $mime): array
    {
        if (! $this->enabled()) {
            throw new RuntimeException('Machine-screen extraction is not configured. Check the Google project and service-account settings.');
        }

        $prepared = $this->preprocessor->prepare($contents, $mime);

        try {
            $response = Http::acceptJson()
                ->asJson()
                ->withToken($this->accessTokens->token())
                ->withHeaders(['x-goog-user-project' => $this->projectId()])
                ->timeout((int) config('designhub.machine_screen_extraction.timeout_seconds', 60))
                ->post($this->endpoint(), [
                    'contents' => [[
                        'role' => 'user',
                        'parts' => [
                            ['text' => $this->prompt()],
                            ['inlineData' => [
                                'mimeType' => $prepared['mime'],
                                'data' => base64_encode($prepared['contents']),
                            ]],
                        ],
                    ]],
                    'generationConfig' => [
                        'temperature' => 0.1,
                        'maxOutputTokens' => 4096,
                        'responseMimeType' => 'application/json',
                        'responseSchema' => $this->responseSchema(),
                    ],
                ]);
        } catch (ConnectionException $exception) {
            throw new RuntimeException('Unable to connect to Gemini for machine-screen extraction.', previous: $exception);
        }

        if (! $response->successful()) {
            Log::warning('Vertex AI machine-screen extraction failed.', [
                'status' => $response->status(),
                'model' => config('designhub.machine_screen_extraction.model'),
                'response' => $response->json() ?: $response->body(),
            ]);

            if ($response->status() === 404) {
                throw new RuntimeException('The configured Gemini model is unavailable. Please update the machine-screen model setting.');
            }

            throw new RuntimeException('Google could not read this machine screen right now. Please try again.');
        }

        $parts = $response->json('candidates.0.content.parts', []);
        $texts = collect(is_array($parts) ? $parts : [])
            ->pluck('text')
            ->filter(fn (mixed $text): bool => is_string($text) && trim($text) !== '')
            ->values()
            ->all();

        if ($texts === []) {
            throw new RuntimeException('Gemini did not return machine-screen details.');
        }

        $extraction = $this->decodeExtraction($texts);

        if (! is_array($extraction)) {
            Log::warning('Vertex AI machine-screen response could not be decoded.', [
                'model' => config('designhub.machine_screen_extraction.model'),
                'finish_reason' => $response->json('candidates.0.finishReason'),
                'text_part_count' => count($texts),
                'text_length' => array_sum(array_map('strlen', $texts)),
            ]);

            throw new RuntimeException('Gemini returned an unreadable machine-screen response.');
        }

        return [
            'model' => (string) config('designhub.machine_screen_extraction.model'),
            'extraction' => $extraction,
            'rawResponse' => $response->json(),
        ];
    }

    private function endpoint(): string
    {
        $location = (string) config('designhub.machine_screen_extraction.location', 'global');
        $model = rawurlencode((string) config('designhub.machine_screen_extraction.model', 'gemini-3.5-flash'));
        $base = $location === 'global'
            ? 'https://aiplatform.googleapis.com'
            : 'https://aiplatform.'.rawurlencode($location).'.rep.googleapis.com';

        return sprintf(
            '%s/v1/projects/%s/locations/%s/publishers/google/models/%s:generateContent',
            $base,
            rawurlencode($this->projectId()),
            rawurlencode($location),
            $model,
        );
    }

    private function projectId(): string
    {
        return (string) config('designhub.machine_screen_extraction.project_id');
    }

    /**
     * Gemini can return structured JSON in a later content part or wrap it in a
     * Markdown code fence despite the requested response MIME type.
     *
     * @param  list<string>  $texts
     * @return array<string, mixed>|null
     */
    private function decodeExtraction(array $texts): ?array
    {
        foreach ([...$texts, implode("\n", $texts)] as $text) {
            $text = trim($text, "\xEF\xBB\xBF \n\r\t\v\0");
            $candidates = [$text];

            if (preg_match('/^```(?:json)?\s*(.*?)\s*```$/is', $text, $matches) === 1) {
                $candidates[] = trim($matches[1]);
            }

            $firstBrace = strpos($text, '{');
            $lastBrace = strrpos($text, '}');

            if ($firstBrace !== false && $lastBrace !== false && $lastBrace > $firstBrace) {
                $candidates[] = substr($text, $firstBrace, $lastBrace - $firstBrace + 1);
            }

            foreach (array_unique($candidates) as $candidate) {
                $decoded = json_decode($candidate, true);

                if (is_array($decoded)) {
                    return $decoded;
                }
            }
        }

        return null;
    }

    private function prompt(): string
    {
        return <<<'PROMPT'
Read the visible information from this textile or embroidery machine screen.
Return only the requested structured fields. Do not guess hidden or unreadable values: use null instead.
Treat a value before a slash as the current count and the value after a slash as the total count.
Remove thousands separators from numeric values. Keep measurements in millimetres.
Return needle and areaMm only when those values are visibly identified on the screen; otherwise use null.
Read Sequin Used and Bead Used as counts by channel A through H. Return null for an absent row or an unreadable channel. Preserve explicit zeros. A hyphen between a channel letter and count is a separator, not a minus sign.
Include all visible screen text in rawVisibleText and add a short warning for every ambiguous value.
Confidence must be a number from 0 to 1 describing the overall extraction quality.
PROMPT;
    }

    /** @return array<string, mixed> */
    private function responseSchema(): array
    {
        $nullableString = ['type' => 'STRING', 'nullable' => true];
        $nullableInteger = ['type' => 'INTEGER', 'nullable' => true];
        $nullableNumber = ['type' => 'NUMBER', 'nullable' => true];
        $channels = [
            'type' => 'OBJECT',
            'nullable' => true,
            'properties' => array_fill_keys(range('A', 'H'), $nullableInteger),
            'required' => range('A', 'H'),
        ];

        return [
            'type' => 'OBJECT',
            'properties' => [
                'designName' => $nullableString,
                'fileExtension' => $nullableString,
                'currentStitchCount' => $nullableInteger,
                'totalStitchCount' => $nullableInteger,
                'needle' => $nullableInteger,
                'areaMm' => $nullableNumber,
                'colorCount' => $nullableInteger,
                'currentColorNumber' => $nullableInteger,
                'currentColorName' => $nullableString,
                'rpm' => $nullableInteger,
                'xPositionMm' => $nullableNumber,
                'yPositionMm' => $nullableNumber,
                'frameNumber' => $nullableInteger,
                'widthMm' => $nullableNumber,
                'heightMm' => $nullableNumber,
                'sequinUsed' => $channels,
                'beadUsed' => $channels,
                'rawVisibleText' => ['type' => 'STRING'],
                'warnings' => ['type' => 'ARRAY', 'items' => ['type' => 'STRING']],
                'confidence' => ['type' => 'NUMBER'],
            ],
            'required' => [
                'designName', 'fileExtension', 'currentStitchCount', 'totalStitchCount', 'needle', 'areaMm',
                'colorCount', 'currentColorNumber', 'currentColorName', 'rpm',
                'xPositionMm', 'yPositionMm', 'frameNumber', 'widthMm', 'heightMm',
                'sequinUsed', 'beadUsed',
                'rawVisibleText', 'warnings', 'confidence',
            ],
        ];
    }
}
