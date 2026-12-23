<?php

declare(strict_types=1);

namespace App\Import;

/**
 * Чтение первого листа XLSX-файла в строки. Поддерживает общие строки
 * (sharedStrings), inline-строки, числа и пропущенные ячейки.
 */
final class XlsxReader
{
    private const NS_MAIN = 'http://schemas.openxmlformats.org/spreadsheetml/2006/main';
    private const NS_REL = 'http://schemas.openxmlformats.org/officeDocument/2006/relationships';
    private const NS_PKG_REL = 'http://schemas.openxmlformats.org/package/2006/relationships';

    /**
     * @return list<array{number: int, cells: list<string>}>
     */
    public function read(string $path, int $maxRows): array
    {
        if (!class_exists(\DOMDocument::class)) {
            throw new ImportException('Для импорта XLSX требуется расширение PHP DOM.');
        }

        $zip = ZipReader::open($path);
        $workbookXml = $zip->read('xl/workbook.xml');
        if ($workbookXml === null) {
            throw new ImportException('Файл не является корректным XLSX: отсутствует xl/workbook.xml.');
        }
        $workbook = $this->loadXml($workbookXml);
        $sheetPath = $this->findFirstSheetPath($zip, $workbook);
        $sheetXml = $zip->read($sheetPath);
        if ($sheetXml === null) {
            throw new ImportException('В XLSX-файле не найден лист с данными.');
        }

        $sharedStrings = $this->readSharedStrings($zip);
        $sheet = $this->loadXml($sheetXml);
        $sheetData = $sheet->getElementsByTagNameNS(self::NS_MAIN, 'sheetData')->item(0);
        if ($sheetData === null) {
            return [];
        }

        $rows = [];
        $rowElements = $sheetData->getElementsByTagNameNS(self::NS_MAIN, 'row');
        $lastRowNumber = 0;

        for ($i = 0; $i < $rowElements->length; $i++) {
            $rowElement = $rowElements->item($i);
            if (!$rowElement instanceof \DOMElement) {
                continue;
            }
            $rowAttr = $rowElement->getAttribute('r');
            $rowNumber = $rowAttr !== '' && ctype_digit($rowAttr) ? (int) $rowAttr : $lastRowNumber + 1;
            $lastRowNumber = $rowNumber;

            $cellsByColumn = [];
            $lastColumn = -1;
            $cellElements = $rowElement->getElementsByTagNameNS(self::NS_MAIN, 'c');
            for ($j = 0; $j < $cellElements->length; $j++) {
                $cellElement = $cellElements->item($j);
                if (!$cellElement instanceof \DOMElement) {
                    continue;
                }
                $ref = $cellElement->getAttribute('r');
                $column = $ref !== '' ? self::columnIndex($ref) : $lastColumn + 1;
                if ($column === null) {
                    throw new ImportException('Файл не является корректным XLSX-архивом.');
                }
                $lastColumn = $column;
                $cellsByColumn[$column] = $this->cellValue($cellElement, $sharedStrings);
            }

            if ($cellsByColumn === []) {
                continue;
            }
            $maxColumn = max(array_keys($cellsByColumn));
            $cells = [];
            for ($column = 0; $column <= $maxColumn; $column++) {
                $cells[] = $cellsByColumn[$column] ?? '';
            }
            if (self::isEmptyRow($cells)) {
                continue;
            }

            $rows[] = ['number' => $rowNumber, 'cells' => $cells];
            if (count($rows) > $maxRows + 1) {
                throw new ImportException('Файл содержит слишком много строк. Максимум: ' . $maxRows . '.');
            }
        }

        return $rows;
    }

    private function loadXml(string $xml): \DOMDocument
    {
        if (stripos($xml, '<!DOCTYPE') !== false) {
            throw new ImportException('Файл не является корректным XLSX-архивом.');
        }

        $dom = new \DOMDocument();
        $previous = libxml_use_internal_errors(true);
        try {
            $loaded = $dom->loadXML($xml, LIBXML_NONET | LIBXML_COMPACT);
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previous);
        }
        if (!$loaded) {
            throw new ImportException('Не удалось прочитать XLSX-файл.');
        }
        return $dom;
    }

    private function findFirstSheetPath(ZipReader $zip, \DOMDocument $workbook): string
    {
        $targets = [];
        $relsXml = $zip->read('xl/_rels/workbook.xml.rels');
        if ($relsXml !== null) {
            $rels = $this->loadXml($relsXml);
            $relationships = $rels->getElementsByTagNameNS(self::NS_PKG_REL, 'Relationship');
            for ($i = 0; $i < $relationships->length; $i++) {
                $rel = $relationships->item($i);
                if (!$rel instanceof \DOMElement) {
                    continue;
                }
                $id = $rel->getAttribute('Id');
                $target = $rel->getAttribute('Target');
                if ($id !== '' && $target !== '' && strtolower($rel->getAttribute('TargetMode')) !== 'external') {
                    $targets[$id] = self::resolveTarget($target);
                }
            }
        }

        $sheets = $workbook->getElementsByTagNameNS(self::NS_MAIN, 'sheet');
        for ($i = 0; $i < $sheets->length; $i++) {
            $sheet = $sheets->item($i);
            if (!$sheet instanceof \DOMElement) {
                continue;
            }
            $relId = $sheet->getAttributeNS(self::NS_REL, 'id');
            if ($relId !== '' && isset($targets[$relId]) && $zip->has($targets[$relId])) {
                return $targets[$relId];
            }
        }

        if ($zip->has('xl/worksheets/sheet1.xml')) {
            return 'xl/worksheets/sheet1.xml';
        }
        throw new ImportException('В XLSX-файле не найден лист с данными.');
    }

    private static function resolveTarget(string $target): string
    {
        $target = str_replace('\\', '/', $target);
        if (str_starts_with($target, '/')) {
            return ltrim($target, '/');
        }

        $parts = [];
        foreach (explode('/', 'xl/' . $target) as $part) {
            if ($part === '' || $part === '.') {
                continue;
            }
            if ($part === '..') {
                array_pop($parts);
                continue;
            }
            $parts[] = $part;
        }
        return implode('/', $parts);
    }

    /**
     * @return list<string>
     */
    private function readSharedStrings(ZipReader $zip): array
    {
        $xml = $zip->read('xl/sharedStrings.xml');
        if ($xml === null) {
            return [];
        }

        $dom = $this->loadXml($xml);
        $strings = [];
        $items = $dom->getElementsByTagNameNS(self::NS_MAIN, 'si');
        for ($i = 0; $i < $items->length; $i++) {
            $item = $items->item($i);
            if (!$item instanceof \DOMElement) {
                continue;
            }
            $text = '';
            $textNodes = $item->getElementsByTagNameNS(self::NS_MAIN, 't');
            for ($j = 0; $j < $textNodes->length; $j++) {
                $textNode = $textNodes->item($j);
                if ($textNode !== null) {
                    $text .= $textNode->textContent;
                }
            }
            $strings[] = $text;
        }
        return $strings;
    }

    /**
     * @param list<string> $sharedStrings
     */
    private function cellValue(\DOMElement $cell, array $sharedStrings): string
    {
        $type = $cell->getAttribute('t');
        if ($type === 'inlineStr') {
            $text = '';
            $textNodes = $cell->getElementsByTagNameNS(self::NS_MAIN, 't');
            for ($i = 0; $i < $textNodes->length; $i++) {
                $textNode = $textNodes->item($i);
                if ($textNode !== null) {
                    $text .= $textNode->textContent;
                }
            }
            return $text;
        }

        $valueNode = $cell->getElementsByTagNameNS(self::NS_MAIN, 'v')->item(0);
        $raw = $valueNode !== null ? $valueNode->textContent : '';
        if ($type === 's') {
            if (!ctype_digit($raw)) {
                return '';
            }
            return $sharedStrings[(int) $raw] ?? '';
        }
        return $raw;
    }

    private static function columnIndex(string $ref): ?int
    {
        if (preg_match('/^([A-Z]+)\d+$/', strtoupper($ref), $matches) !== 1) {
            return null;
        }
        $index = 0;
        foreach (str_split($matches[1]) as $letter) {
            $index = $index * 26 + (ord($letter) - 64);
        }
        $index--;
        return ($index >= 0 && $index <= 16383) ? $index : null;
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
