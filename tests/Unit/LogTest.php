<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Log;
use PHPUnit\Framework\TestCase;

final class LogTest extends TestCase
{
    protected function setUp(): void
    {
        Log::reset();
        @unlink(Log::directory() . '/app.log');
    }

    public function testDirectoryIsOverriddenForTests(): void
    {
        self::assertStringContainsString('file_collection_tests', Log::directory());
    }

    public function testWritesStructuredLine(): void
    {
        Log::info('unit.test_event', ['key' => 'value']);

        $content = (string) file_get_contents(Log::directory() . '/app.log');
        self::assertStringContainsString('[info] unit.test_event', $content);
        self::assertStringContainsString('"key":"value"', $content);
        self::assertStringContainsString('"cli":true', $content);
        self::assertMatchesRegularExpression('/^\[\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}\]/', $content);
    }

    public function testEmptyContextGetsRequestMetadata(): void
    {
        Log::warning('unit.empty');

        $line = trim((string) file_get_contents(Log::directory() . '/app.log'));
        self::assertStringEndsWith('}', $line);
        self::assertStringContainsString('{"cli":true}', $line);
    }

    public function testLevelsAreWritten(): void
    {
        Log::error('unit.error');
        Log::warning('unit.warning');
        Log::info('unit.info');

        $content = (string) file_get_contents(Log::directory() . '/app.log');
        self::assertStringContainsString('[error] unit.error', $content);
        self::assertStringContainsString('[warning] unit.warning', $content);
        self::assertStringContainsString('[info] unit.info', $content);
    }
}
