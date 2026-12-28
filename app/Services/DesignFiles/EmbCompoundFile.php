<?php

namespace App\Services\DesignFiles;

use RuntimeException;

/** Read the named streams of a bounded OLE compound file without opening embedded objects. */
final class EmbCompoundFile
{
    private const END = 0xfffffffe;

    private int $sectorSize;
    private string $fat;
    private string $miniFat;
    private string $miniStream;
    private array $entries = [];

    public function __construct(private readonly string $bytes)
    {
        if (strlen($bytes) < 512 || ! str_starts_with($bytes, hex2bin('d0cf11e0a1b11ae1'))) {
            throw new RuntimeException('This file is not an OLE-based EMB design.');
        }
        $shift = unpack('v', $bytes, 30)[1];
        if (! in_array($shift, [9, 12], true) || substr($bytes, 28, 2) !== "\xfe\xff"
            || unpack('v', $bytes, 32)[1] !== 6 || self::word($bytes, 56) !== 4096) {
            throw new RuntimeException('Unsupported EMB container layout.');
        }
        $this->sectorSize = 1 << $shift;
        $count = self::word($bytes, 44);
        if ($count < 1 || $count > 109) {
            throw new RuntimeException('Unsupported EMB allocation table.');
        }
        $this->fat = '';
        for ($i = 0; $i < $count; $i++) {
            $this->fat .= $this->sector(self::word($bytes, 76 + $i * 4));
        }
        $directory = $this->chain(self::word($bytes, 48), null);
        if (($directory[66] ?? '') !== "\x05") {
            throw new RuntimeException('Missing EMB root directory.');
        }
        $this->miniStream = $this->chain(self::word($directory, 116), self::word($directory, 120));
        $this->miniFat = $this->chain(self::word($bytes, 60), self::word($bytes, 64) * $this->sectorSize);
        for ($offset = 128; $offset < strlen($directory); $offset += 128) {
            if ($directory[$offset + 66] !== "\x02") {
                continue;
            }
            $length = unpack('v', $directory, $offset + 64)[1];
            if ($length < 2 || $length > 64 || $length % 2 !== 0) {
                throw new RuntimeException('Invalid EMB stream name.');
            }
            $name = mb_convert_encoding(substr($directory, $offset, $length - 2), 'UTF-8', 'UTF-16LE');
            $this->entries[$name] = [self::word($directory, $offset + 116), self::word($directory, $offset + 120)];
        }
    }

    public function stream(string $name): ?string
    {
        if (! isset($this->entries[$name])) {
            return null;
        }
        [$start, $size] = $this->entries[$name];

        return $this->chain($start, $size, $size < 4096);
    }

    private function sector(int $id): string
    {
        $offset = ($id + 1) * $this->sectorSize;
        if ($offset + $this->sectorSize > strlen($this->bytes)) {
            throw new RuntimeException('Invalid EMB sector address.');
        }

        return substr($this->bytes, $offset, $this->sectorSize);
    }

    private function chain(int $id, ?int $size, bool $mini = false): string
    {
        $table = $mini ? $this->miniFat : $this->fat;
        $seen = [];
        $result = '';
        while ($id !== self::END && ($size === null || strlen($result) < $size)) {
            if (isset($seen[$id]) || $id * 4 + 4 > strlen($table)) {
                throw new RuntimeException('Invalid EMB sector chain.');
            }
            $seen[$id] = true;
            $result .= $mini ? substr($this->miniStream, $id * 64, 64) : $this->sector($id);
            $id = self::word($table, $id * 4);
        }
        if ($size !== null && strlen($result) < $size) {
            throw new RuntimeException('Incomplete EMB stream.');
        }

        return $size === null ? $result : substr($result, 0, $size);
    }

    public static function word(string $bytes, int $offset): int
    {
        if ($offset < 0 || $offset + 4 > strlen($bytes)) {
            throw new RuntimeException('Incomplete EMB data.');
        }

        return unpack('V', $bytes, $offset)[1];
    }
}
