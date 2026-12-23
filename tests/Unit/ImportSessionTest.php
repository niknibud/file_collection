<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Import\ImportSession;
use PHPUnit\Framework\TestCase;

final class ImportSessionTest extends TestCase
{
    protected function setUp(): void
    {
        $_SESSION = [];
    }

    protected function tearDown(): void
    {
        $_SESSION = [];
    }

    public function testSavesAndReturnsPreviewForOwner(): void
    {
        $session = new ImportSession();
        $data = ['class_id' => 1, 'class_name' => '7А', 'file_name' => 'a.csv', 'rows' => []];

        $session->savePreview(10, $data);
        $preview = $session->getPreview(10);

        self::assertNotNull($preview);
        self::assertMatchesRegularExpression('/^[0-9a-f]{64}$/', (string) $preview['token']);
        self::assertSame(1, $preview['class_id']);
        self::assertSame('7А', $preview['class_name']);
        self::assertSame('a.csv', $preview['file_name']);

        $session->savePreview(10, $data);
        $second = $session->getPreview(10);
        self::assertNotNull($second);
        self::assertNotSame($preview['token'], $second['token']);
    }

    public function testReturnsNullForOtherUserAndClearsPreview(): void
    {
        $session = new ImportSession();
        $session->savePreview(10, ['class_id' => 1]);

        self::assertNull($session->getPreview(11));
        self::assertArrayNotHasKey('student_import_preview', $_SESSION);
    }

    public function testExpiredPreviewIsCleared(): void
    {
        $session = new ImportSession();
        $session->savePreview(10, ['class_id' => 1]);
        $_SESSION['student_import_preview']['created_at'] = time() - IMPORT_PREVIEW_TTL - 1;

        self::assertNull($session->getPreview(10));
        self::assertArrayNotHasKey('student_import_preview', $_SESSION);
    }

    public function testCorruptedPreviewIsCleared(): void
    {
        $valid = [
            'token'      => str_repeat('a', 64),
            'user_id'    => 10,
            'created_at' => time(),
            'data'       => ['class_id' => 1],
        ];
        $cases = [
            ['token' => 123] + $valid,
            ['token' => ''] + $valid,
            ['user_id' => '10'] + $valid,
            ['created_at' => 'now'] + $valid,
            ['data' => 'broken'] + $valid,
        ];

        foreach ($cases as $stored) {
            $_SESSION['student_import_preview'] = $stored;
            self::assertNull((new ImportSession())->getPreview(10));
            self::assertArrayNotHasKey('student_import_preview', $_SESSION);
        }
    }

    public function testPreviewIsValidAtExactTtlBoundary(): void
    {
        $session = new ImportSession();
        $session->savePreview(10, ['class_id' => 1]);
        $now = time();
        $_SESSION['student_import_preview']['created_at'] = $now - IMPORT_PREVIEW_TTL;

        self::assertNotNull($session->getPreview(10));
    }

    public function testClearPreview(): void
    {
        $session = new ImportSession();
        $session->savePreview(10, ['class_id' => 1]);
        $session->clearPreview();

        self::assertNull($session->getPreview(10));
    }

    public function testReportIsOneTimeAndBoundToUser(): void
    {
        $session = new ImportSession();
        $report = ['class_id' => 1, 'imported' => [], 'skipped' => []];

        $session->saveReport(10, $report);
        self::assertNull($session->takeReport(11));
        self::assertArrayNotHasKey('student_import_report', $_SESSION);

        $session->saveReport(10, $report);
        self::assertSame($report, $session->takeReport(10));
        self::assertNull($session->takeReport(10));
    }

    public function testCorruptedReportReturnsNull(): void
    {
        $session = new ImportSession();
        $_SESSION['student_import_report'] = ['user_id' => 10, 'data' => 'broken'];

        self::assertNull($session->takeReport(10));
    }
}
