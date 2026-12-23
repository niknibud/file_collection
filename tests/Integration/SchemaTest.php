<?php

declare(strict_types=1);

namespace Tests\Integration;

use PDO;
use Tests\AppTestCase;
use Tests\Support\Database;

final class SchemaTest extends AppTestCase
{
    protected function setUp(): void
    {
        $this->requireDatabase();
    }

    public function testRequiredTablesExist(): void
    {
        /** @var PDO $pdo */
        $pdo = Database::pdo();
        $tables = $pdo->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN);

        foreach (['users', 'classes', 'uploads', 'login_attempts', 'schema_migrations'] as $table) {
            self::assertContains($table, $tables, "Нет таблицы {$table}");
        }
    }

    public function testInitialMigrationIsRecorded(): void
    {
        /** @var PDO $pdo */
        $pdo = Database::pdo();
        $versions = $pdo->query('SELECT version FROM schema_migrations')->fetchAll(PDO::FETCH_COLUMN);

        self::assertContains('001_initial', $versions);
    }

    public function testPropertyTimestampsUseApplicationTimezone(): void
    {
        /** @var PDO $pdo */
        $pdo = Database::pdo();
        $offset = (string) $pdo->query('SELECT @@session.time_zone')->fetchColumn();

        self::assertMatchesRegularExpression('/^[+-]\d{2}:\d{2}$/', $offset);
        self::assertSame('+03:00', $offset);
    }
}
