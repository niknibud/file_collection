<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Http\Request;
use PHPUnit\Framework\TestCase;

final class RequestTest extends TestCase
{
    protected function setUp(): void
    {
        $_SERVER = [];
        $_GET = [];
        $_POST = [];
        $_FILES = [];
    }

    public function testMethodDefaultsToGet(): void
    {
        $request = new Request();
        self::assertSame('GET', $request->method());
        self::assertFalse($request->isPost());

        $_SERVER['REQUEST_METHOD'] = 'post';
        self::assertSame('POST', $request->method());
        self::assertTrue($request->isPost());
    }

    public function testParameterAccessors(): void
    {
        $_GET = ['page' => '2', 'id' => '7'];
        $_POST = ['username' => 'student', 'id' => '9'];
        $_FILES = ['file' => ['name' => 'a.txt']];

        $request = new Request();
        self::assertSame('2', $request->get('page'));
        self::assertSame('student', $request->post('username'));
        self::assertSame('9', $request->input('id'));
        self::assertSame('2', $request->input('page'));
        self::assertSame('fallback', $request->input('missing', 'fallback'));
        self::assertSame(['name' => 'a.txt'], $request->file('file'));
        self::assertNull($request->file('missing'));
        self::assertSame(9, $request->intParam('id'));
        self::assertSame(7, $request->intParam('id', 'get'));
        self::assertSame(0, $request->intParam('missing'));
        self::assertSame(0, $request->intParam('page'));
    }

    public function testRouteFromForcedConstant(): void
    {
        $_SERVER['FC_ROUTE'] = 'admin';
        self::assertSame('admin', (new Request())->route());
    }

    public function testRouteFromQueryIsSanitized(): void
    {
        $_GET['route'] = 'log$in!';
        self::assertSame('login', (new Request())->route());
    }

    public function testRouteFromPathInfo(): void
    {
        $_SERVER['PATH_INFO'] = '/dashboard/';
        self::assertSame('dashboard', (new Request())->route());
    }

    public function testRouteFromScriptName(): void
    {
        $_SERVER['SCRIPT_NAME'] = '/admin.php';
        self::assertSame('admin', (new Request())->route());

        $_SERVER['SCRIPT_NAME'] = '/index.php';
        self::assertSame('index', (new Request())->route());

        unset($_SERVER['SCRIPT_NAME']);
        self::assertSame('index', (new Request())->route());
    }

    public function testIpIsTruncatedTo45Chars(): void
    {
        $_SERVER['REMOTE_ADDR'] = str_repeat('1', 60);
        self::assertSame(45, strlen(Request::ip()));

        unset($_SERVER['REMOTE_ADDR']);
        self::assertSame('', Request::ip());
    }

    public function testIsHttps(): void
    {
        self::assertFalse(Request::isHttps());

        $_SERVER['HTTPS'] = 'on';
        self::assertTrue(Request::isHttps());

        $_SERVER['HTTPS'] = 'off';
        self::assertFalse(Request::isHttps());

        $_SERVER['SERVER_PORT'] = '443';
        self::assertTrue(Request::isHttps());

        unset($_SERVER['HTTPS'], $_SERVER['SERVER_PORT']);
        $_SERVER['HTTP_X_FORWARDED_PROTO'] = 'https';
        self::assertTrue(Request::isHttps());
    }
}
