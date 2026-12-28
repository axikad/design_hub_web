<?php

namespace App\Services\DesignFiles;

use App\Services\DesignFiles\Contracts\DesignFileMetadataParser;
use RuntimeException;

final class EmbMetadataParser implements DesignFileMetadataParser
{
    public function extensions(): array
    {
        return ['emb'];
    }

    public function formatName(): string
    {
        return 'Wilcom EMB';
    }

    public function parse(string $path): array
    {
        $size = filesize($path);
        if ($size === false || $size > 16777216) {
            throw new RuntimeException('Choose a readable EMB file up to 16 MB.');
        }
        $bytes = file_get_contents($path);
        if ($bytes === false) {
            throw new RuntimeException('Unable to read this EMB file.');
        }
        $file = new EmbCompoundFile($bytes);
        $stream = $file->stream("\x05WilcomDesignInformationDDD");
        if ($stream === null) {
            throw new RuntimeException('This EMB version does not contain the supported Wilcom property stream.');
        }
        $properties = $this->properties($stream);
        $units = $properties['unit conversion info'] ?? null;
        $scale = null;
        if (is_string($units) && strlen($units) === 16) {
            [$mm, $inches] = array_values(unpack('e2', $units));
            if (is_finite($mm) && is_finite($inches) && $mm > 0 && abs($mm - $inches * 25.4) <= $mm * 0.000001) {
                $scale = $mm;
            }
        }

        return [
            'label' => null,
            'stitchCount' => $this->countProperty($properties, 'number of stitches'),
            'threadColorCount' => $this->countProperty($properties, 'number of colours'),
            'colorChangeCount' => $this->countProperty($properties, 'number of colour changes'),
            'machine' => $properties['embroidery machine name'] ?? null,
            'trimCount' => $this->countProperty($properties, 'number of trims'),
            'widthMm' => $this->dimension($properties['design width'] ?? null, $scale),
            'heightMm' => $this->dimension($properties['design height'] ?? null, $scale),
            'preview' => $this->preview($file->stream('DESIGN_ICON')),
        ];
    }

    private function countProperty(array $properties, string $name): ?int
    {
        $value = $properties[$name] ?? null;

        return is_int($value) && $value <= 0x7fffffff ? $value : null;
    }

    private function dimension(mixed $value, ?float $scale): ?float
    {
        if ($scale === null || ! is_float($value) || $value <= 0 || ! is_finite($value * $scale)) {
            return null;
        }

        return round($value * $scale, 2);
    }

    private function properties(string $stream): array
    {
        if (! str_starts_with($stream, "\xfe\xff") || EmbCompoundFile::word($stream, 24) !== 1) {
            throw new RuntimeException('Unsupported Wilcom property set.');
        }
        $start = EmbCompoundFile::word($stream, 44);
        $size = EmbCompoundFile::word($stream, $start);
        $count = EmbCompoundFile::word($stream, $start + 4);
        if ($count > 1024 || $start + $size > strlen($stream) || 8 + $count * 8 > $size) {
            throw new RuntimeException('Invalid Wilcom property table.');
        }
        $offsets = [];
        for ($i = 0; $i < $count; $i++) {
            $entry = $start + 8 + $i * 8;
            $position = $start + EmbCompoundFile::word($stream, $entry + 4);
            if ($position < $start + 8 + $count * 8 || $position + 8 > $start + $size) {
                throw new RuntimeException('Invalid Wilcom property offset.');
            }
            $offsets[EmbCompoundFile::word($stream, $entry)] = $position;
        }
        if (! isset($offsets[0])) {
            throw new RuntimeException('The EMB file has no property names.');
        }
        $cursor = $offsets[0];
        // Wilcom's string-wrapped dictionary has an empty first entry instead of a count.
        $wrapped = substr($stream, $cursor, 13) === pack('V3C', 30, 0, 1, 0);
        if ($wrapped) {
            $cursor += 13;
            $names = $count;
        } else {
            $names = EmbCompoundFile::word($stream, $cursor);
            $cursor += 4;
        }
        if ($names > 1024) {
            throw new RuntimeException('Unsupported Wilcom property dictionary.');
        }
        $values = [];
        for ($i = 0; $i < $names && $cursor < $start + $size; $i++) {
            $id = EmbCompoundFile::word($stream, $cursor);
            $length = EmbCompoundFile::word($stream, $cursor + 4);
            $cursor += 8;
            if ($length < 1 || $length > 256 || $cursor + $length > $start + $size) {
                throw new RuntimeException('Invalid Wilcom property name.');
            }
            $name = strtolower(rtrim(substr($stream, $cursor, $length), "\0"));
            $cursor += $length;
            if (! isset($offsets[$id])) {
                continue;
            }
            $position = $offsets[$id];
            $type = EmbCompoundFile::word($stream, $position);
            $value = $position + 4;
            if ($type === 3 && $name !== 'embroidery machine name') {
                $values[$name] = EmbCompoundFile::word($stream, $value);
            } elseif ($type === 5 && $value + 8 <= $start + $size && $name !== 'embroidery machine name') {
                $values[$name] = unpack('e', $stream, $value)[1];
            } elseif (($type === 30 && $name === 'embroidery machine name') || ($type === 65 && $name === 'unit conversion info')) {
                $length = EmbCompoundFile::word($stream, $value);
                if ($length <= 256 && $value + 4 + $length <= $start + $size) {
                    $data = substr($stream, $value + 4, $length);
                    $values[$name] = $type === 30 ? mb_convert_encoding(rtrim($data, "\0"), 'UTF-8', 'Windows-1252') : $data;
                }
            }
        }

        return $values;
    }

    private function preview(?string $icon): ?string
    {
        if ($icon === null || strlen($icon) < 6 || strlen($icon) > 2097152) {
            return null;
        }
        if (! str_starts_with($icon, 'BM') && ! str_starts_with($icon, "\xff\xd8\xff")) {
            $size = EmbCompoundFile::word($icon, 0);
            if ($size < 1 || $size > 2097152) {
                return null;
            }
            $icon = @gzuncompress(substr($icon, 4), $size);
            if ($icon === false || strlen($icon) !== $size) {
                return null;
            }
        }
        $info = @getimagesizefromstring($icon);
        if (! $info || ! in_array($info[2], [IMAGETYPE_BMP, IMAGETYPE_JPEG], true)
            || $info[0] > 1024 || $info[1] > 1024 || ! function_exists('imagecreatefromstring')) {
            return null;
        }
        $image = @imagecreatefromstring($icon);
        if (! $image) {
            return null;
        }
        ob_start();
        imagepng($image);

        return 'data:image/png;base64,'.base64_encode(ob_get_clean());
    }
}
