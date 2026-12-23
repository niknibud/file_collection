<?php

declare(strict_types=1);

namespace App;

use RuntimeException;

/**
 * Минимальный DI-контейнер с ручными фабриками (без рефлексии и внешних пакетов).
 */
final class Container
{
    /** @var array<string, callable> */
    private array $factories = [];

    /** @var array<string, mixed> */
    private array $instances = [];

    /** @var array<string, bool> */
    private array $shared = [];

    /** @var array<string, true> */
    private array $resolving = [];

    public function set(string $id, callable $factory, bool $shared = true): void
    {
        $this->factories[$id] = $factory;
        $this->shared[$id] = $shared;
        unset($this->instances[$id]);
    }

    public function get(string $id): mixed
    {
        if (array_key_exists($id, $this->instances)) {
            return $this->instances[$id];
        }
        if (!isset($this->factories[$id])) {
            throw new RuntimeException("Сервис не зарегистрирован в контейнере: {$id}");
        }
        if (isset($this->resolving[$id])) {
            throw new RuntimeException("Циклическая зависимость при создании: {$id}");
        }

        $this->resolving[$id] = true;
        try {
            $instance = ($this->factories[$id])($this);
        } finally {
            unset($this->resolving[$id]);
        }
        if ($this->shared[$id] ?? true) {
            $this->instances[$id] = $instance;
        }

        return $instance;
    }

    public function has(string $id): bool
    {
        return isset($this->factories[$id]);
    }
}
