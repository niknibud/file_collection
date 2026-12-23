<?php

declare(strict_types=1);

namespace App\Import;

/**
 * Минимальный read-only читатель ZIP-архивов для XLSX.
 *
 * Использует только zlib (gzinflate), чтобы не зависеть от ext-zip,
 * которого может не быть на виртуальном хостинге. Поддерживает методы
 * хранения (0) и deflate (8), ZIP64 и шифрование не поддерживаются.
 */
final class ZipReader
{
    private const MAX_ENTRIES = 2000;
    private const MAX_ENTRY_SIZE = 10 * 1024 * 1024;
    private const MAX_TOTAL_SIZE = 30 * 1024 * 1024;
    private const EOCD_SIGNATURE = "PK\x05\x06";
    private const CD_SIGNATURE = "PK\x01\x02";
    private const LOCAL_SIGNATURE = "PK\x03\x04";

    /**
     * @param array<string, array{method: int, flags: int, crc: int, compressed_size: int, size: int, offset: int}> $entries
     */
    private function __construct(
        private readonly string $path,
        private readonly int $fileSize,
        private readonly array $entries,
    ) {
    }

    public static function open(string $path): self
    {
        $fileSize = @filesize($path);
        if ($fileSize === false || $fileSize < 22) {
            throw new ImportException('Файл не является корректным XLSX-архивом.');
        }

        $handle = @fopen($path, 'rb');
        if ($handle === false) {
            throw new ImportException('Не удалось открыть загруженный файл.');
        }

        try {
            $tailSize = min($fileSize, 22 + 65535);
            if (fseek($handle, $fileSize - $tailSize) !== 0) {
                throw new ImportException('Файл не является корректным XLSX-архивом.');
            }
            $tail = fread($handle, $tailSize);
            if (!is_string($tail) || strlen($tail) < 22) {
                throw new ImportException('Файл не является корректным XLSX-архивом.');
            }

            $eocdPos = strrpos($tail, self::EOCD_SIGNATURE);
            if ($eocdPos === false || strlen($tail) - $eocdPos < 22) {
                throw new ImportException('Файл не является корректным XLSX-архивом.');
            }

            /** @var array{entries: int, cd_size: int, cd_offset: int}|false $eocd */
            $eocd = unpack('vdisk/vcd_disk/ventries_disk/ventries/Vcd_size/Vcd_offset/vcomment_len', substr($tail, $eocdPos + 4, 18));
            if ($eocd === false) {
                throw new ImportException('Файл не является корректным XLSX-архивом.');
            }
            if ($eocd['entries'] > self::MAX_ENTRIES) {
                throw new ImportException('XLSX-файл содержит слишком много внутренних файлов.');
            }
            if ($eocd['cd_offset'] + $eocd['cd_size'] > $fileSize) {
                throw new ImportException('Файл не является корректным XLSX-архивом.');
            }

            if (fseek($handle, $eocd['cd_offset']) !== 0) {
                throw new ImportException('Файл не является корректным XLSX-архивом.');
            }
            $cdData = $eocd['entries'] > 0 ? fread($handle, $eocd['cd_size']) : '';
            if (!is_string($cdData) || strlen($cdData) < $eocd['cd_size']) {
                throw new ImportException('Файл не является корректным XLSX-архивом.');
            }
        } finally {
            fclose($handle);
        }

        $entries = [];
        $pos = 0;
        $cdLength = strlen($cdData);
        $totalSize = 0;

        for ($i = 0; $i < $eocd['entries']; $i++) {
            if ($pos + 46 > $cdLength || substr($cdData, $pos, 4) !== self::CD_SIGNATURE) {
                throw new ImportException('Файл не является корректным XLSX-архивом.');
            }

            /** @var array{flags: int, method: int, crc: int, compressed_size: int, size: int, name_len: int, extra_len: int, comment_len: int, offset: int}|false $header */
            $header = unpack(
                'vver_made/vver_need/vflags/vmethod/vmtime/vmdate/Vcrc/Vcompressed_size/Vsize/vname_len/vextra_len/vcomment_len/vdisk_start/vint_attr/Vext_attr/Voffset',
                substr($cdData, $pos + 4, 42)
            );
            if ($header === false) {
                throw new ImportException('Файл не является корректным XLSX-архивом.');
            }

            $recordLength = 46 + $header['name_len'] + $header['extra_len'] + $header['comment_len'];
            if ($pos + $recordLength > $cdLength) {
                throw new ImportException('Файл не является корректным XLSX-архивом.');
            }

            $name = str_replace('\\', '/', substr($cdData, $pos + 46, $header['name_len']));
            $pos += $recordLength;

            if ($name === '' || $name === '/' || str_contains($name, "\0")) {
                continue;
            }
            if (($header['flags'] & 0x0001) !== 0) {
                throw new ImportException('Зашифрованные XLSX-файлы не поддерживаются.');
            }
            if (!in_array($header['method'], [0, 8], true)) {
                throw new ImportException('XLSX-файл использует неподдерживаемый метод сжатия.');
            }
            if ($header['size'] > self::MAX_ENTRY_SIZE) {
                throw new ImportException('XLSX-файл слишком большой после распаковки.');
            }
            $totalSize += $header['size'];
            if ($totalSize > self::MAX_TOTAL_SIZE) {
                throw new ImportException('XLSX-файл слишком большой после распаковки.');
            }
            if ($header['offset'] + 30 > $fileSize) {
                throw new ImportException('Файл не является корректным XLSX-архивом.');
            }

            $entries[$name] ??= [
                'method'          => $header['method'],
                'flags'           => $header['flags'],
                'crc'             => $header['crc'],
                'compressed_size' => $header['compressed_size'],
                'size'            => $header['size'],
                'offset'          => $header['offset'],
            ];
        }

        return new self($path, $fileSize, $entries);
    }

    public function has(string $name): bool
    {
        return isset($this->entries[$name]);
    }

    public function read(string $name): ?string
    {
        $entry = $this->entries[$name] ?? null;
        if ($entry === null) {
            return null;
        }
        if ($entry['compressed_size'] > $this->fileSize) {
            throw new ImportException('Файл не является корректным XLSX-архивом.');
        }

        $handle = @fopen($this->path, 'rb');
        if ($handle === false) {
            throw new ImportException('Не удалось открыть загруженный файл.');
        }

        try {
            if (fseek($handle, $entry['offset']) !== 0) {
                throw new ImportException('Файл не является корректным XLSX-архивом.');
            }
            $local = fread($handle, 30);
            if (!is_string($local) || strlen($local) < 30 || substr($local, 0, 4) !== self::LOCAL_SIGNATURE) {
                throw new ImportException('Файл не является корректным XLSX-архивом.');
            }
            /** @var array{name_len: int, extra_len: int}|false $localHeader */
            $localHeader = unpack('vname_len/vextra_len', substr($local, 26, 4));
            if ($localHeader === false) {
                throw new ImportException('Файл не является корректным XLSX-архивом.');
            }

            $dataOffset = $entry['offset'] + 30 + $localHeader['name_len'] + $localHeader['extra_len'];
            if ($dataOffset + $entry['compressed_size'] > $this->fileSize) {
                throw new ImportException('Файл не является корректным XLSX-архивом.');
            }

            $compressed = '';
            if ($entry['compressed_size'] > 0) {
                if (fseek($handle, $dataOffset) !== 0) {
                    throw new ImportException('Файл не является корректным XLSX-архивом.');
                }
                $compressed = fread($handle, $entry['compressed_size']);
                if (!is_string($compressed) || strlen($compressed) !== $entry['compressed_size']) {
                    throw new ImportException('Файл не является корректным XLSX-архивом.');
                }
            }
        } finally {
            fclose($handle);
        }

        if ($entry['method'] === 0) {
            $content = $compressed;
        } else {
            if (!function_exists('gzinflate')) {
                throw new ImportException('Для чтения XLSX требуется расширение PHP zlib.');
            }
            $content = @gzinflate($compressed, $entry['size'] + 1);
            if (!is_string($content)) {
                throw new ImportException('Не удалось распаковать XLSX-файл.');
            }
        }

        if (strlen($content) !== $entry['size']) {
            throw new ImportException('Не удалось распаковать XLSX-файл.');
        }
        if (sprintf('%u', crc32($content)) !== sprintf('%u', $entry['crc'])) {
            throw new ImportException('XLSX-файл повреждён.');
        }

        return $content;
    }
}
