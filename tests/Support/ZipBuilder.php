<?php

declare(strict_types=1);

namespace Tests\Support;

use RuntimeException;

/**
 * Сборка простого ZIP-архива для тестов (без ext-zip).
 */
final class ZipBuilder
{
    /** @var list<array{name: string, data: string, method: int, flags: int}> */
    private array $entries = [];

    public function add(string $name, string $data, int $method = 8, int $flags = 0): self
    {
        $this->entries[] = ['name' => $name, 'data' => $data, 'method' => $method, 'flags' => $flags];
        return $this;
    }

    public function build(): string
    {
        $local = '';
        $central = '';
        $offset = 0;

        foreach ($this->entries as $entry) {
            if ($entry['method'] === 8) {
                $compressed = gzdeflate($entry['data']);
                if ($compressed === false) {
                    throw new RuntimeException('Не удалось сжать данные');
                }
            } else {
                $compressed = $entry['data'];
            }

            $name = $entry['name'];
            $nameLength = strlen($name);
            $size = strlen($entry['data']);
            $compressedSize = strlen($compressed);
            $crc = crc32($entry['data']);

            $localHeader = pack(
                'VvvvvvVVVvv',
                0x04034b50,
                20,
                $entry['flags'],
                $entry['method'],
                0,
                0,
                $crc,
                $compressedSize,
                $size,
                $nameLength,
                0
            );
            $local .= $localHeader . $name . $compressed;

            $central .= pack(
                'VvvvvvvVVVvvvvvVV',
                0x02014b50,
                20,
                20,
                $entry['flags'],
                $entry['method'],
                0,
                0,
                $crc,
                $compressedSize,
                $size,
                $nameLength,
                0,
                0,
                0,
                0,
                0,
                $offset
            ) . $name;
            $offset += strlen($localHeader) + $nameLength + $compressedSize;
        }

        $count = count($this->entries);
        $eocd = pack(
            'VvvvvVVv',
            0x06054b50,
            0,
            0,
            $count,
            $count,
            strlen($central),
            $offset,
            0
        );

        return $local . $central . $eocd;
    }

    public function write(string $path): string
    {
        file_put_contents($path, $this->build());
        return $path;
    }
}
