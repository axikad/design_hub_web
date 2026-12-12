<?php

namespace Tests\Unit;

use App\Support\MachineScreenSpecifications;
use PHPUnit\Framework\TestCase;

class MachineScreenSpecificationsTest extends TestCase
{
    public function test_it_maps_extracted_values_into_standard_specifications(): void
    {
        $resolved = MachineScreenSpecifications::resolve([], [
            'values' => [
                'currentStitchCount' => 1200,
                'totalStitchCount' => 15482,
                'needle' => 7,
                'areaMm' => 36.5,
                'heightMm' => 230,
                'widthMm' => 150.5,
            ],
        ]);

        $this->assertSame(15482, $resolved['stitchCount']);
        $this->assertSame(7, $resolved['needle']);
        $this->assertSame(36.5, $resolved['area']);
        $this->assertSame(230, $resolved['height']);
        $this->assertSame(150.5, $resolved['width']);
    }

    public function test_reviewed_values_take_precedence_over_extraction(): void
    {
        $resolved = MachineScreenSpecifications::resolve([
            'stitchCount' => 16000,
            'needle' => 8,
            'area' => 40,
            'height' => 240,
            'width' => 160,
        ], [
            'values' => [
                'totalStitchCount' => 15482,
                'needle' => 7,
                'areaMm' => 36.5,
                'heightMm' => 230,
                'widthMm' => 150.5,
            ],
        ]);

        $this->assertSame(16000, $resolved['stitchCount']);
        $this->assertSame(8, $resolved['needle']);
        $this->assertSame(40, $resolved['area']);
        $this->assertSame(240, $resolved['height']);
        $this->assertSame(160, $resolved['width']);
    }
}
