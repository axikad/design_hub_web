<?php

namespace Tests\Unit;

use App\Services\GeminiImagePreprocessor;
use App\Services\GoogleCloudAccessTokenService;
use App\Services\MachineScreenExtractionService;
use Illuminate\Support\Facades\Http;
use Mockery;
use Tests\TestCase;

class MachineScreenExtractionServiceTest extends TestCase
{
    public function test_it_reads_fenced_json_from_a_later_gemini_content_part(): void
    {
        config([
            'designhub.machine_screen_extraction.enabled' => true,
            'designhub.machine_screen_extraction.project_id' => 'test-project',
            'designhub.machine_screen_extraction.location' => 'global',
            'designhub.machine_screen_extraction.model' => 'gemini-test',
            'designhub.image_matching.gemini.credentials' => __FILE__,
        ]);

        $accessTokens = Mockery::mock(GoogleCloudAccessTokenService::class);
        $accessTokens->shouldReceive('token')->once()->andReturn('test-token');

        $preprocessor = Mockery::mock(GeminiImagePreprocessor::class);
        $preprocessor->shouldReceive('prepare')->once()->andReturn([
            'contents' => 'prepared-image',
            'mime' => 'image/jpeg',
        ]);

        Http::fake([
            '*' => Http::response([
                'candidates' => [[
                    'content' => ['parts' => [
                        ['text' => 'I will return the structured result.'],
                        ['text' => "```json\n{\"designName\":\"FLOWER\",\"totalStitchCount\":32109}\n```"],
                    ]],
                    'finishReason' => 'STOP',
                ]],
            ]),
        ]);

        $result = (new MachineScreenExtractionService($accessTokens, $preprocessor))
            ->extract('image-bytes', 'image/jpeg');

        $this->assertSame('FLOWER', $result['extraction']['designName']);
        $this->assertSame(32109, $result['extraction']['totalStitchCount']);
    }
}
