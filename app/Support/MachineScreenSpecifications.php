<?php

namespace App\Support;

final class MachineScreenSpecifications
{
    public static function enabledChannels(?array $data, ?array $fields): ?array
    {
        foreach (['sequinUsed', 'beadUsed'] as $field) {
            if (! ($fields[$field] ?? false)) {
                unset($data['values'][$field]);
            }
        }

        return $data;
    }

    /**
     * Copy reviewed machine-screen values into the standard design-type fields.
     * Explicitly reviewed specification values take precedence over extraction.
     *
     * @param  array<string, mixed>  $specifications
     * @param  array<string, mixed>|null  $machineScreenData
     * @return array{stitchCount: int, needle: int, area: int|float, height: int|float, width: int|float}
     */
    public static function resolve(array $specifications, ?array $machineScreenData): array
    {
        $values = is_array($machineScreenData['values'] ?? null)
            ? $machineScreenData['values']
            : [];

        return [
            'stitchCount' => (int) self::numeric(
                $specifications['stitchCount'] ?? null,
                $values['totalStitchCount'] ?? null,
                $values['currentStitchCount'] ?? null,
            ),
            'needle' => (int) self::numeric(
                $specifications['needle'] ?? null,
                $values['needle'] ?? null,
            ),
            'area' => self::numeric(
                $specifications['area'] ?? null,
                $values['areaMm'] ?? null,
            ),
            'height' => self::numeric(
                $specifications['height'] ?? null,
                $values['heightMm'] ?? null,
            ),
            'width' => self::numeric(
                $specifications['width'] ?? null,
                $values['widthMm'] ?? null,
            ),
        ];
    }

    private static function numeric(mixed ...$candidates): int|float
    {
        foreach ($candidates as $candidate) {
            if ($candidate !== null && $candidate !== '' && is_numeric($candidate)) {
                return $candidate + 0;
            }
        }

        return 0;
    }
}
