<?php

declare(strict_types=1);

namespace Tests\Support;

use RuntimeException;

/**
 * Генерирует минимальный корректный XLSX для тестов.
 */
final class XlsxBuilder
{
    private const NS_MAIN = 'http://schemas.openxmlformats.org/spreadsheetml/2006/main';
    private const NS_REL = 'http://schemas.openxmlformats.org/officeDocument/2006/relationships';
    private const NS_PKG_REL = 'http://schemas.openxmlformats.org/package/2006/relationships';

    /**
     * @param list<list<string|int|null>|null> $rows строки начиная с 1-й; null — пустая строка
     * @param 'shared'|'inline' $mode
     */
    public static function build(array $rows, string $mode = 'shared', string $sheetTarget = 'worksheets/sheet1.xml'): string
    {
        $sharedStrings = [];
        $sheetRows = '';

        foreach ($rows as $rowIndex => $row) {
            $rowNumber = $rowIndex + 1;
            if ($row === null) {
                $sheetRows .= '<row r="' . $rowNumber . '"></row>';
                continue;
            }

            $sheetRows .= '<row r="' . $rowNumber . '">';
            foreach ($row as $columnIndex => $value) {
                if ($value === null) {
                    continue;
                }
                $ref = self::columnName($columnIndex) . $rowNumber;
                if (is_int($value)) {
                    $sheetRows .= '<c r="' . $ref . '"><v>' . $value . '</v></c>';
                    continue;
                }
                $escaped = htmlspecialchars($value, ENT_XML1 | ENT_QUOTES, 'UTF-8');
                if ($mode === 'inline') {
                    $sheetRows .= '<c r="' . $ref . '" t="inlineStr"><is><t xml:space="preserve">'
                        . $escaped . '</t></is></c>';
                    continue;
                }
                if (!isset($sharedStrings[$value])) {
                    $sharedStrings[$value] = count($sharedStrings);
                }
                $sheetRows .= '<c r="' . $ref . '" t="s"><v>' . $sharedStrings[$value] . '</v></c>';
            }
            $sheetRows .= '</row>';
        }

        $workbook = '<?xml version="1.0" encoding="UTF-8"?>'
            . '<workbook xmlns="' . self::NS_MAIN . '" xmlns:r="' . self::NS_REL . '">'
            . '<sheets><sheet name="Лист1" sheetId="1" r:id="rId1"/></sheets></workbook>';

        $rels = '<?xml version="1.0" encoding="UTF-8"?>'
            . '<Relationships xmlns="' . self::NS_PKG_REL . '">'
            . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet"'
            . ' Target="' . htmlspecialchars($sheetTarget, ENT_XML1 | ENT_QUOTES, 'UTF-8') . '"/>'
            . '</Relationships>';

        $sheet = '<?xml version="1.0" encoding="UTF-8"?>'
            . '<worksheet xmlns="' . self::NS_MAIN . '"><sheetData>' . $sheetRows . '</sheetData></worksheet>';

        $zip = (new ZipBuilder())
            ->add('[Content_Types].xml', '<?xml version="1.0" encoding="UTF-8"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"/>')
            ->add('xl/workbook.xml', $workbook)
            ->add('xl/_rels/workbook.xml.rels', $rels)
            ->add('xl/worksheets/sheet1.xml', $sheet);

        if ($mode === 'shared') {
            $items = '';
            foreach ($sharedStrings as $text => $index) {
                $escaped = htmlspecialchars((string) $text, ENT_XML1 | ENT_QUOTES, 'UTF-8');
                $items .= '<si><t xml:space="preserve">' . $escaped . '</t></si>';
            }
            $sharedXml = '<?xml version="1.0" encoding="UTF-8"?>'
                . '<sst xmlns="' . self::NS_MAIN . '" count="' . count($sharedStrings) . '" uniqueCount="'
                . count($sharedStrings) . '">' . $items . '</sst>';
            $zip->add('xl/sharedStrings.xml', $sharedXml);
        }

        return $zip->build();
    }

    /**
     * @param list<list<string|int|null>|null> $rows
     * @param 'shared'|'inline' $mode
     */
    public static function write(string $path, array $rows, string $mode = 'shared', string $sheetTarget = 'worksheets/sheet1.xml'): string
    {
        $data = self::build($rows, $mode, $sheetTarget);
        if (file_put_contents($path, $data) === false) {
            throw new RuntimeException('Не удалось записать XLSX-файл');
        }
        return $path;
    }

    private static function columnName(int $index): string
    {
        $name = '';
        $index++;
        while ($index > 0) {
            $remainder = ($index - 1) % 26;
            $name = chr(65 + $remainder) . $name;
            $index = intdiv($index - 1, 26);
        }
        return $name;
    }
}
