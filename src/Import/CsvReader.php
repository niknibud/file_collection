<?php

declare(strict_types=1);

namespace App\Import;

/**
 * Чтение CSV для импорта учеников: определяет кодировку и разделитель,
 * возвращает непустые строки с исходными номерами записей.
 */
final class CsvReader
{
    /**
     * @return list<array{number: int, cells: list<string>}>
     */
    public function read(string $path, int $maxRows): array
    {
        $content = @file_get_contents($path);
        if (!is_string($content)) {
            throw new ImportException('Не удалось прочитать загруженный файл.');
        }

        $content = self::toUtf8($content);
        if (str_contains($content, "\0")) {
            throw new ImportException('Файл CSV содержит двоичные данные.');
        }

        $delimiter = self::detectDelimiter($content);
        $stream = fopen('php://temp', 'r+');
        if ($stream === false) {
            throw new ImportException('Не удалось обработать CSV-файл.');
        }

        try {
            fwrite($stream, $content);
            rewind($stream);

            $rows = [];
            $recordNumber = 0;
            while (($cells = fgetcsv($stream, null, $delimiter, '"', '')) !== false) {
                $recordNumber++;
                $values = array_map(static fn (mixed $cell): string => (string) ($cell ?? ''), $cells);
                if (self::isEmptyRow($values)) {
                    continue;
                }
                $rows[] = ['number' => $recordNumber, 'cells' => $values];
                if (count($rows) > $maxRows + 1) {
                    throw new ImportException('Файл содержит слишком много строк. Максимум: ' . $maxRows . '.');
                }
            }
            return $rows;
        } finally {
            fclose($stream);
        }
    }

    private static function toUtf8(string $content): string
    {
        if (str_starts_with($content, "\xEF\xBB\xBF")) {
            return substr($content, 3);
        }
        if (str_starts_with($content, "\xFF\xFE")) {
            return mb_convert_encoding(substr($content, 2), 'UTF-8', 'UTF-16LE');
        }
        if (str_starts_with($content, "\xFE\xFF")) {
            return mb_convert_encoding(substr($content, 2), 'UTF-8', 'UTF-16BE');
        }
        if (mb_check_encoding($content, 'UTF-8')) {
            return $content;
        }

        // Excel в русской локали часто сохраняет CSV в Windows-1251
        $converted = mb_convert_encoding($content, 'UTF-8', 'Windows-1251');
        if (!mb_check_encoding($converted, 'UTF-8')) {
            throw new ImportException('Не удалось определить кодировку CSV-файла. Сохраните файл в UTF-8.');
        }
        return $converted;
    }

    private static function detectDelimiter(string $content): string
    {
        $line = '';
        foreach (preg_split('/\r\n|\n|\r/', $content) ?: [] as $candidate) {
            if (trim($candidate) !== '') {
                $line = $candidate;
                break;
            }
        }

        $counts = [';' => 0, ',' => 0, "\t" => 0];
        $inQuotes = false;
        $length = strlen($line);
        for ($i = 0; $i < $length; $i++) {
            $char = $line[$i];
            if ($char === '"') {
                if ($inQuotes && $i + 1 < $length && $line[$i + 1] === '"') {
                    $i++;
                    continue;
                }
                $inQuotes = !$inQuotes;
                continue;
            }
            if (!$inQuotes && isset($counts[$char])) {
                $counts[$char]++;
            }
        }

        arsort($counts);
        $delimiter = (string) array_key_first($counts);
        return $counts[$delimiter] > 0 ? $delimiter : ',';
    }

    /**
     * @param list<string> $cells
     */
    private static function isEmptyRow(array $cells): bool
    {
        foreach ($cells as $cell) {
            if (trim($cell) !== '') {
                return false;
            }
        }
        return true;
    }
}
