<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Container;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use stdClass;

final class ContainerTest extends TestCase
{
    public function testSharedInstanceReturnedOnce(): void
    {
        $container = new Container();
        $container->set('service', static fn (): stdClass => new stdClass());

        self::assertSame($container->get('service'), $container->get('service'));
    }

    public function testNonSharedFactoryCalledEachTime(): void
    {
        $container = new Container();
        $container->set('service', static fn (): stdClass => new stdClass(), false);

        self::assertNotSame($container->get('service'), $container->get('service'));
    }

    public function testUnknownServiceThrows(): void
    {
        $container = new Container();

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Сервис не зарегистрирован в контейнере: missing');
        $container->get('missing');
    }

    public function testHasReflectsRegistration(): void
    {
        $container = new Container();
        self::assertFalse($container->has('service'));

        $container->set('service', static fn (): stdClass => new stdClass());
        self::assertTrue($container->has('service'));
    }

    public function testCircularDependencyDetected(): void
    {
        $container = new Container();
        $container->set('a', static fn (Container $c): mixed => $c->get('a'));

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Циклическая зависимость при создании: a');
        $container->get('a');
    }

    public function testFactoryReceivesContainer(): void
    {
        $container = new Container();
        $container->set('dep', static fn (): stdClass => new stdClass());
        $container->set('service', static fn (Container $c): array => ['dep' => $c->get('dep')]);

        /** @var array{dep: stdClass} $service */
        $service = $container->get('service');
        self::assertInstanceOf(stdClass::class, $service['dep']);
    }
}
