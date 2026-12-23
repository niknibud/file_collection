<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Import\ImportException;
use App\Import\XlsxReader;
use PHPUnit\Framework\TestCase;
use Tests\Support\XlsxBuilder;
use Tests\Support\ZipBuilder;

final class XlsxReaderTest extends TestCase
{
    private const NS_MAIN = 'http://schemas.openxmlformats.org/spreadsheetml/2006/main';
    private const NS_REL = 'http://schemas.openxmlformats.org/officeDocument/2006/relationships';
    private const NS_PKG_REL = 'http://schemas.openxmlformats.org/package/2006/relationships';

    /** @var list<string> */
    private array $files = [];

    protected function tearDown(): void
    {
        foreach ($this->files as $file) {
            @unlink($file);
        }
        $this->files = [];
    }

    public function testReadsSharedStringsNumericCellsGapsAndSkipsEmptyRows(): void
    {
        $path = $this->newPath();
        XlsxBuilder::write($path, [
            ['Логин', 'ФИО', 'Пароль'],
            ['ivan', 'Иванов Иван', 'Pass1'],
            null,
            ['petrov', null, 'PetrovPass', 'лишнее'],
            [12345, 'Числов', 'Pass2'],
        ]);

        $rows = (new XlsxReader())->read($path, 100);

        self::assertSame([1, 2, 4, 5], array_column($rows, 'number'));
        self::assertSame(['Логин', 'ФИО', 'Пароль'], $rows[0]['cells']);
        self::assertSame(['ivan', 'Иванов Иван', 'Pass1'], $rows[1]['cells']);
        self::assertSame(['petrov', '', 'PetrovPass', 'лишнее'], $rows[2]['cells']);
        self::assertSame(['12345', 'Числов', 'Pass2'], $rows[3]['cells']);
    }

    public function testReadsInlineStrings(): void
    {
        $path = $this->newPath();
        XlsxBuilder::write($path, [
            ['Логин', 'ФИО', 'Пароль'],
            ['ivan', 'Иванов Иван', 'Pass1'],
        ], 'inline');

        $rows = (new XlsxReader())->read($path, 100);
        self::assertSame(['ivan', 'Иванов Иван', 'Pass1'], $rows[1]['cells']);
    }

    public function testReadsRichSharedStringsMissingRefsAndAbsoluteTarget(): void
    {
        $workbook = '<?xml version="1.0" encoding="UTF-8"?>'
            . '<workbook xmlns="' . self::NS_MAIN . '" '
            . 'xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
            . '<sheets><sheet name="Лист1" sheetId="1" r:id="rId1"/></sheets></workbook>';
        $rels = '<?xml version="1.0" encoding="UTF-8"?>'
            . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            . '<Relationship Id="rId1" Target="/xl/worksheets/sheet1.xml"/>'
            . '<Relationship Id="rId2" Target="http://example.com/sheet.xml" TargetMode="External"/>'
            . '</Relationships>';
        $shared = '<?xml version="1.0" encoding="UTF-8"?>'
            . '<sst xmlns="' . self::NS_MAIN . '">'
            . '<si><r><t>Ива</t></r><r><t>нов</t></r></si>'
            . '<si><t>Иван</t></si></sst>';
        $sheet = '<?xml version="1.0" encoding="UTF-8"?>'
            . '<worksheet xmlns="' . self::NS_MAIN . '"><sheetData>'
            . '<row r="1"><c r="A1" t="s"><v>0</v></c><c t="s"><v>1</v></c>'
            . '<c t="inlineStr"><is><t>X</t></is></c><c t="s"><v>99</v></c>'
            . '<c t="s"><v>bad</v></c></row>'
            . '<row><c r="A2"><v>42</v></c></row>'
            . '</sheetData></worksheet>';

        $path = $this->write(
            (new ZipBuilder())
                ->add('xl/workbook.xml', $workbook)
                ->add('xl/_rels/workbook.xml.rels', $rels)
                ->add('xl/sharedStrings.xml', $shared)
                ->add('xl/worksheets/sheet1.xml', $sheet)
                ->build()
        );

        $rows = (new XlsxReader())->read($path, 100);

        self::assertSame([1, 2], array_column($rows, 'number'));
        self::assertSame(['Иванов', 'Иван', 'X', '', ''], $rows[0]['cells']);
        self::assertSame(['42'], $rows[1]['cells']);
    }

    public function testResolvesRelativeAndParentTargets(): void
    {
        foreach (['/xl/worksheets/sheet1.xml', 'worksheets/sheet1.xml', '../xl/worksheets/sheet1.xml'] as $target) {
            $path = $this->newPath();
            XlsxBuilder::write($path, [['Логин'], ['ivan']], 'shared', $target);
            $rows = (new XlsxReader())->read($path, 10);
            self::assertSame(['Логин'], $rows[0]['cells'], 'Цель листа: ' . $target);
        }
    }

    public function testFallsBackToSheet1WithoutRelationships(): void
    {
        $workbook = '<?xml version="1.0" encoding="UTF-8"?>'
            . '<workbook xmlns="' . self::NS_MAIN . '"><sheets><sheet name="Лист1" sheetId="1"/></sheets></workbook>';
        $sheet = '<?xml version="1.0" encoding="UTF-8"?>'
            . '<worksheet xmlns="' . self::NS_MAIN . '"><sheetData>'
            . '<row r="1"><c r="A1" t="inlineStr"><is><t>Логин</t></is></c></row>'
            . '</sheetData></worksheet>';
        $path = $this->write(
            (new ZipBuilder())
                ->add('xl/workbook.xml', $workbook)
                ->add('xl/worksheets/sheet1.xml', $sheet)
                ->build()
        );

        self::assertSame([['number' => 1, 'cells' => ['Логин']]], (new XlsxReader())->read($path, 10));
    }

    public function testReturnsEmptyRowsWhenSheetDataMissing(): void
    {
        $workbook = '<?xml version="1.0" encoding="UTF-8"?>'
            . '<workbook xmlns="' . self::NS_MAIN . '"><sheets><sheet name="Лист1" sheetId="1"/></sheets></workbook>';
        $sheet = '<?xml version="1.0" encoding="UTF-8"?><worksheet xmlns="' . self::NS_MAIN . '"/>';
        $path = $this->write(
            (new ZipBuilder())
                ->add('xl/workbook.xml', $workbook)
                ->add('xl/worksheets/sheet1.xml', $sheet)
                ->build()
        );

        self::assertSame([], (new XlsxReader())->read($path, 10));
    }

    public function testResolvesSheetTargetVariantsFromRelationships(): void
    {
        $targets = [
            'worksheets/sheet2.xml',
            'worksheets\\sheet2.xml',
            '/xl/worksheets/sheet2.xml',
            './worksheets//sheet2.xml',
            '../xl/worksheets/sheet2.xml',
            'a/../worksheets/./sheet2.xml',
        ];

        foreach ($targets as $target) {
            $escapedTarget = htmlspecialchars($target, ENT_XML1 | ENT_QUOTES, 'UTF-8');
            $path = $this->buildXlsx([
                'xl/workbook.xml'        => $this->workbook('<sheet name="Лист1" sheetId="1" r:id="rId2"/>'),
                'xl/_rels/workbook.xml.rels' => $this->relationships(
                    '<Relationship Id="rId2" Target="' . $escapedTarget . '"/>'
                ),
                'xl/worksheets/sheet1.xml' => $this->sheet('fallback'),
                'xl/worksheets/sheet2.xml' => $this->sheet('target'),
            ]);

            $rows = (new XlsxReader())->read($path, 10);

            self::assertSame('target', $rows[0]['cells'][0], 'Цель листа: ' . $target);
        }
    }

    public function testSkipsInvalidRelationshipsAndSelectsSecondSheet(): void
    {
        $path = $this->buildXlsx([
            'xl/workbook.xml' => $this->workbook(
                '<sheet name="Без связи" sheetId="1"/>'
                . '<sheet name="Внешний" sheetId="2" r:id="rId4"/>'
                . '<sheet name="Чужая связь" sheetId="3" r:id="rIdUnknown"/>'
                . '<sheet name="Цель" sheetId="4" r:id="rId2"/>'
            ),
            'xl/_rels/workbook.xml.rels' => $this->relationships(
                '<Relationship Id="" Target="worksheets/sheet2.xml"/>'
                . '<Relationship Id="rId3" Target=""/>'
                . '<Relationship Id="rId4" Target="worksheets/sheet2.xml" TargetMode="EXTERNAL"/>'
                . '<Relationship Id="rId2" Target="worksheets/sheet2.xml"/>'
            ),
            'xl/worksheets/sheet1.xml' => $this->sheet('fallback'),
            'xl/worksheets/sheet2.xml' => $this->sheet('target'),
        ]);

        $rows = (new XlsxReader())->read($path, 10);

        self::assertSame('target', $rows[0]['cells'][0]);
    }

    public function testFallsBackWhenRelationshipTargetMissingOrExternal(): void
    {
        $missingTarget = $this->buildXlsx([
            'xl/workbook.xml' => $this->workbook('<sheet name="Лист1" sheetId="1" r:id="rId2"/>'),
            'xl/_rels/workbook.xml.rels' => $this->relationships(
                '<Relationship Id="rId2" Target="worksheets/missing.xml"/>'
            ),
            'xl/worksheets/sheet1.xml' => $this->sheet('fallback'),
        ]);
        self::assertSame('fallback', (new XlsxReader())->read($missingTarget, 10)[0]['cells'][0]);

        $externalUppercase = $this->buildXlsx([
            'xl/workbook.xml' => $this->workbook('<sheet name="Лист1" sheetId="1" r:id="rId2"/>'),
            'xl/_rels/workbook.xml.rels' => $this->relationships(
                '<Relationship Id="rId2" Target="worksheets/sheet2.xml" TargetMode="EXTERNAL"/>'
            ),
            'xl/worksheets/sheet1.xml' => $this->sheet('fallback'),
            'xl/worksheets/sheet2.xml' => $this->sheet('target'),
        ]);
        self::assertSame('fallback', (new XlsxReader())->read($externalUppercase, 10)[0]['cells'][0]);
    }

    public function testSkipsRelationshipWithEmptyTarget(): void
    {
        $path = $this->buildXlsx([
            'xl/workbook.xml' => $this->workbook('<sheet name="Лист1" sheetId="1" r:id="rId2"/>'),
            'xl/_rels/workbook.xml.rels' => $this->relationships('<Relationship Id="rId2" Target=""/>'),
            'xl/worksheets/sheet1.xml' => $this->sheet('fallback'),
            'xl' => $this->sheet('weird'),
        ]);

        $rows = (new XlsxReader())->read($path, 10);

        self::assertSame('fallback', $rows[0]['cells'][0]);
    }

    public function testRowNumbersAndMissingCellRefs(): void
    {
        $path = $this->buildXlsx([
            'xl/workbook.xml' => $this->workbook('<sheet name="Лист1" sheetId="1"/>'),
            'xl/worksheets/sheet1.xml' => $this->sheetRaw(
                '<row r="5"><c r="A5" t="inlineStr"><is><t>first</t></is></c></row>'
                . '<row><c t="inlineStr"><is><t>second</t></is></c></row>'
                . '<row r="abc"><c r="B7" t="inlineStr"><is><t>x</t></is></c></row>'
            ),
        ]);

        $rows = (new XlsxReader())->read($path, 10);

        self::assertSame([5, 6, 7], array_column($rows, 'number'));
        self::assertSame(['first'], $rows[0]['cells']);
        self::assertSame(['second'], $rows[1]['cells']);
        self::assertSame(['', 'x'], $rows[2]['cells']);
    }

    public function testColumnReferencesLowercaseMultiLetterAndBoundaries(): void
    {
        $path = $this->buildXlsx([
            'xl/workbook.xml' => $this->workbook('<sheet name="Лист1" sheetId="1"/>'),
            'xl/worksheets/sheet1.xml' => $this->sheetRaw(
                '<row r="1">'
                . '<c r="a1" t="inlineStr"><is><t>lower</t></is></c>'
                . '<c r="AA1" t="inlineStr"><is><t>double</t></is></c>'
                . '<c r="XFD1" t="inlineStr"><is><t>max</t></is></c>'
                . '</row>'
            ),
        ]);

        $cells = (new XlsxReader())->read($path, 10)[0]['cells'];

        self::assertCount(16384, $cells);
        self::assertSame('lower', $cells[0]);
        self::assertSame('double', $cells[26]);
        self::assertSame('max', $cells[16383]);
    }

    public function testRejectsInvalidCellReferences(): void
    {
        foreach (['_A1', 'A1x', 'A1-', 'A', 'XFE1'] as $ref) {
            $path = $this->buildXlsx([
                'xl/workbook.xml' => $this->workbook('<sheet name="Лист1" sheetId="1"/>'),
                'xl/worksheets/sheet1.xml' => $this->sheetRaw(
                    '<row r="1"><c r="' . $ref . '"><v>1</v></c></row>'
                ),
            ]);

            try {
                (new XlsxReader())->read($path, 10);
                self::fail('Некорректная ссылка должна отклоняться: ' . $ref);
            } catch (ImportException $e) {
                self::assertSame('Файл не является корректным XLSX-архивом.', $e->getMessage());
            }
        }
    }

    public function testSharedStringIndexWithLeadingZeros(): void
    {
        $shared = '<?xml version="1.0" encoding="UTF-8"?>'
            . '<sst xmlns="' . self::NS_MAIN . '"><si><t>zero</t></si><si><t>one</t></si></sst>';
        $path = $this->buildXlsx([
            'xl/workbook.xml'         => $this->workbook('<sheet name="Лист1" sheetId="1"/>'),
            'xl/worksheets/sheet1.xml' => $this->sheetRaw('<row r="1"><c r="A1" t="s"><v>01</v></c></row>'),
            'xl/sharedStrings.xml'    => $shared,
        ]);

        self::assertSame([['number' => 1, 'cells' => ['one']]], (new XlsxReader())->read($path, 10));
    }

    public function testReadsRichInlineStringAndSkipsWhitespaceRows(): void
    {
        $path = $this->buildXlsx([
            'xl/workbook.xml' => $this->workbook('<sheet name="Лист1" sheetId="1"/>'),
            'xl/worksheets/sheet1.xml' => $this->sheetRaw(
                '<row r="1"><c r="A1" t="inlineStr"><is><r><t>Ив</t></r><r><t>ан</t></r></is></c></row>'
                . '<row r="2"><c r="A2" t="inlineStr"><is><t>   </t></is></c></row>'
                . '<row r="3"><c r="A3" t="inlineStr"><is><t>ok</t></is></c></row>'
            ),
        ]);

        $rows = (new XlsxReader())->read($path, 10);

        self::assertSame([1, 3], array_column($rows, 'number'));
        self::assertSame(['Иван'], $rows[0]['cells']);
        self::assertSame(['ok'], $rows[1]['cells']);
    }

    public function testRejectsDoctypeAndMalformedXmlWithExactMessages(): void
    {
        $doctype = $this->write(
            (new ZipBuilder())
                ->add('xl/workbook.xml', '<!DOCTYPE x [<!ENTITY e "x">]><workbook/>')
                ->build()
        );
        try {
            (new XlsxReader())->read($doctype, 10);
            self::fail('DOCTYPE должен отклоняться');
        } catch (ImportException $e) {
            self::assertSame('Файл не является корректным XLSX-архивом.', $e->getMessage());
        }

        $malformed = $this->write(
            (new ZipBuilder())->add('xl/workbook.xml', '<workbook')->build()
        );
        try {
            (new XlsxReader())->read($malformed, 10);
            self::fail('Некорректный XML должен отклоняться');
        } catch (ImportException $e) {
            self::assertSame('Не удалось прочитать XLSX-файл.', $e->getMessage());
        }
    }

    public function testRestoresLibxmlErrorStateAndClearsErrors(): void
    {
        $malformed = $this->write(
            (new ZipBuilder())->add('xl/workbook.xml', '<workbook')->build()
        );

        libxml_use_internal_errors(false);
        try {
            (new XlsxReader())->read($malformed, 10);
        } catch (ImportException) {
        }
        self::assertFalse(libxml_use_internal_errors());

        libxml_use_internal_errors(true);
        try {
            (new XlsxReader())->read($malformed, 10);
        } catch (ImportException) {
        }
        self::assertTrue(libxml_use_internal_errors());
        self::assertSame([], libxml_get_errors());
        libxml_use_internal_errors(false);

        $emptyWorkbook = $this->write(
            (new ZipBuilder())->add('xl/workbook.xml', '')->build()
        );
        libxml_use_internal_errors(false);
        try {
            (new XlsxReader())->read($emptyWorkbook, 10);
            self::fail('Пустой XML должен приводить к исключению');
        } catch (\ValueError) {
        }
        self::assertFalse(libxml_use_internal_errors());
    }

    public function testRejectsArchiveWithoutWorkbookOrSheet(): void
    {
        $empty = $this->write((new ZipBuilder())->build());
        try {
            (new XlsxReader())->read($empty, 10);
            self::fail('Архив без workbook.xml должен отклоняться');
        } catch (ImportException $e) {
            self::assertSame('Файл не является корректным XLSX: отсутствует xl/workbook.xml.', $e->getMessage());
        }

        $noSheet = $this->buildXlsx([
            'xl/workbook.xml' => $this->workbook('<sheet name="Лист1" sheetId="1"/>'),
        ]);
        try {
            (new XlsxReader())->read($noSheet, 10);
            self::fail('Архив без листа должен отклоняться');
        } catch (ImportException $e) {
            self::assertSame('В XLSX-файле не найден лист с данными.', $e->getMessage());
        }
    }

    public function testAllowsHeaderAndExactRowLimit(): void
    {
        $path = $this->newPath();
        XlsxBuilder::write($path, [
            ['Логин', 'ФИО', 'Пароль'],
            ['ivan', 'Иванов', 'Pass1'],
        ]);

        self::assertCount(2, (new XlsxReader())->read($path, 1));
    }

    public function testEnforcesRowLimit(): void
    {
        $path = $this->newPath();
        XlsxBuilder::write($path, [
            ['Логин', 'ФИО', 'Пароль'],
            ['ivan', 'Иванов', 'Pass1'],
            ['petr', 'Петров', 'Pass2'],
        ]);

        $this->expectException(ImportException::class);
        $this->expectExceptionMessage('Файл содержит слишком много строк. Максимум: 1.');
        (new XlsxReader())->read($path, 1);
    }

    public function testRejectsInvalidArchivesAndXml(): void
    {
        $cases = [
            $this->write('plain text'),
            $this->write((new ZipBuilder())->add('xl/workbook.xml', 'bad xml')->build()),
            $this->write((new ZipBuilder())->add('xl/workbook.xml', '<?xml version="1.0"?><workbook/>')->build()),
            $this->write((new ZipBuilder())->add('xl/workbook.xml', '<!DOCTYPE x [<!ENTITY e "x">]><workbook/>')->build()),
            $this->write(
                (new ZipBuilder())
                    ->add('xl/workbook.xml', '<workbook xmlns="' . self::NS_MAIN . '" '
                        . 'xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
                        . '<sheets><sheet r:id="rId1"/></sheets></workbook>')
                    ->add('xl/worksheets/sheet1.xml', '<worksheet xmlns="' . self::NS_MAIN . '"><sheetData>'
                        . '<row r="1"><c r="1A"><v>x</v></c></row></sheetData></worksheet>')
                    ->build()
            ),
        ];

        foreach ($cases as $path) {
            try {
                (new XlsxReader())->read($path, 10);
                self::fail('Некорректный XLSX должен отклоняться');
            } catch (ImportException $e) {
                self::assertNotSame('', $e->getMessage());
            }
        }
    }

    /**
     * @param array<string, string> $files
     */
    private function buildXlsx(array $files): string
    {
        $zip = new ZipBuilder();
        foreach ($files as $name => $content) {
            $zip->add($name, $content);
        }
        return $this->write($zip->build());
    }

    private function workbook(string $sheets): string
    {
        return '<?xml version="1.0" encoding="UTF-8"?>'
            . '<workbook xmlns="' . self::NS_MAIN . '" xmlns:r="' . self::NS_REL . '">'
            . '<sheets>' . $sheets . '</sheets></workbook>';
    }

    private function relationships(string $relationships): string
    {
        return '<?xml version="1.0" encoding="UTF-8"?>'
            . '<Relationships xmlns="' . self::NS_PKG_REL . '">' . $relationships . '</Relationships>';
    }

    private function sheet(string $text): string
    {
        return $this->sheetRaw(
            '<row r="1"><c r="A1" t="inlineStr"><is><t>'
            . htmlspecialchars($text, ENT_XML1 | ENT_QUOTES, 'UTF-8')
            . '</t></is></c></row>'
        );
    }

    private function sheetRaw(string $rows): string
    {
        return '<?xml version="1.0" encoding="UTF-8"?>'
            . '<worksheet xmlns="' . self::NS_MAIN . '"><sheetData>' . $rows . '</sheetData></worksheet>';
    }

    private function newPath(): string
    {
        $path = tempnam(sys_get_temp_dir(), 'fc_xlsx_');
        self::assertIsString($path);
        $this->files[] = $path;
        return $path;
    }

    private function write(string $data): string
    {
        $path = $this->newPath();
        file_put_contents($path, $data);
        return $path;
    }
}
