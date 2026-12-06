<?php

declare(strict_types=1);

namespace Poczta\Tests\Database;

use PHPUnit\Framework\TestCase;
use Poczta\Config\DatabaseConfig;
use Poczta\Database\Database;
use Poczta\Database\Migrator;

final class MigratorTest extends TestCase
{
    public function testCreatesSchemaOnceOnSqlite(): void
    {
        $db = Database::connect(new DatabaseConfig(driver: 'sqlite', path: ':memory:'));
        $migrator = new Migrator($db, dirname(__DIR__, 2) . '/migrations');

        self::assertSame(['001_init'], $migrator->migrate());
        self::assertSame([], $migrator->migrate());

        $tables = array_column(
            $db->fetchAll("SELECT name FROM sqlite_master WHERE type = 'table' AND name NOT LIKE 'sqlite_%' ORDER BY name"),
            'name'
        );
        self::assertSame(
            ['check_runs', 'folder_state', 'mailbox_status', 'notifications', 'run_messages', 'schema_migrations'],
            $tables
        );
    }

    public function testScheduledSlotIsUniquePerMailbox(): void
    {
        $db = Database::connect(new DatabaseConfig(driver: 'sqlite', path: ':memory:'));
        (new Migrator($db, dirname(__DIR__, 2) . '/migrations'))->migrate();

        $insert = "INSERT INTO check_runs (mailbox_key, trigger_type, slot_at, started_at, status) VALUES (?, ?, ?, '2026-12-06 17:00:00', 'ok')";
        $db->execute($insert, ['praca', 'manual', null]);
        $db->execute($insert, ['praca', 'manual', null]); // ręczne sprawdzenia bez ograniczeń
        $db->execute($insert, ['praca', 'scheduled', '2026-12-06 17:00:00']);

        $this->expectException(\PDOException::class);
        $db->execute($insert, ['praca', 'scheduled', '2026-12-06 17:00:00']);
    }
}
