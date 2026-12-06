<?php

declare(strict_types=1);

namespace Poczta\Database;

/**
 * Wykonuje pliki migrations/<sterownik>/NNN_nazwa.sql, które nie zostały jeszcze zastosowane.
 * Zastosowane wersje zapisuje w tabeli schema_migrations.
 */
final class Migrator
{
    public function __construct(private readonly Database $db, private readonly string $migrationsDir)
    {
    }

    /** @return list<string> nazwy zastosowanych właśnie migracji */
    public function migrate(): array
    {
        $this->db->pdo->exec(
            'CREATE TABLE IF NOT EXISTS schema_migrations (version VARCHAR(128) NOT NULL PRIMARY KEY, applied_at VARCHAR(19) NOT NULL)'
        );
        $applied = array_column($this->db->fetchAll('SELECT version FROM schema_migrations'), 'version');

        $done = [];
        foreach ($this->pending($applied) as $version => $file) {
            foreach ($this->statements((string) file_get_contents($file)) as $sql) {
                $this->db->pdo->exec($sql);
            }
            $this->db->execute(
                'INSERT INTO schema_migrations (version, applied_at) VALUES (?, ?)',
                [$version, Database::formatDate(new \DateTimeImmutable())]
            );
            $done[] = $version;
        }

        return $done;
    }

    /**
     * @param list<string> $applied
     * @return array<string, string> wersja => ścieżka pliku
     */
    private function pending(array $applied): array
    {
        $files = glob($this->migrationsDir . '/' . $this->db->driver . '/*.sql') ?: [];
        sort($files);

        $pending = [];
        foreach ($files as $file) {
            $version = basename($file, '.sql');
            if (!in_array($version, $applied, true)) {
                $pending[$version] = $file;
            }
        }

        return $pending;
    }

    /** Dzieli plik SQL na pojedyncze polecenia (średnik na końcu linii), pomijając komentarze "--". */
    private function statements(string $sql): array
    {
        $sql = preg_replace('/^\s*--.*$/m', '', $sql) ?? $sql;
        $parts = preg_split('/;\s*$/m', $sql) ?: [];

        return array_values(array_filter(array_map('trim', $parts), fn ($s) => $s !== ''));
    }
}
