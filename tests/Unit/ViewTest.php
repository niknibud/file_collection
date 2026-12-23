<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\View;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class ViewTest extends TestCase
{
    private string $dir;

    protected function setUp(): void
    {
        $this->dir = sys_get_temp_dir() . '/fc_view_' . bin2hex(random_bytes(4));
        mkdir($this->dir . '/partials', 0777, true);

        file_put_contents($this->dir . '/layout.php', 'L[<?= $content ?>]');
        file_put_contents($this->dir . '/page.php', 'P:<?= $e($name) ?>');
        file_put_contents($this->dir . '/partials/alerts.php', 'A:<?= $e($message) ?>');
    }

    protected function tearDown(): void
    {
        foreach (['/partials/alerts.php', '/partials', '/layout.php', '/page.php'] as $path) {
            @unlink($this->dir . $path);
        }
        @rmdir($this->dir . '/partials');
        @rmdir($this->dir);
    }

    public function testEscapesHtml(): void
    {
        self::assertSame(
            '&lt;script&gt;&quot;x&quot;&amp;&#039;',
            View::e('<script>"x"&\'')
        );
        self::assertSame('', View::e(null));
    }

    public function testRenderWrapsContentInLayout(): void
    {
        $view = new View($this->dir);
        self::assertSame('L[P:&lt;b&gt;]', $view->render('page', ['name' => '<b>']));
    }

    public function testPartialUsesEscaping(): void
    {
        $view = new View($this->dir);
        self::assertSame('A:&lt;i&gt;', $view->partial('alerts', ['message' => '<i>']));
    }

    public function testMissingTemplateThrows(): void
    {
        $view = new View($this->dir);

        $this->expectException(RuntimeException::class);
        $view->render('missing');
    }
}
