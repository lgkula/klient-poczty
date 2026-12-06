<?php

declare(strict_types=1);

namespace Poczta\Database;

use PDO;
use Poczta\Config\DatabaseConfig;

/** Cienka nakładka na PDO. Wszystkie daty w bazie są w UTC, format "Y-m-d H:i:s". */
final class Database
{
    public const DATE_FORMAT = 'Y-m-d H:i:s';

    private function __construct(public readonly PDO $pdo, public readonly string $driver)
    {
    }

    public static function connect(DatabaseConfig $config): self
    {
        $pdo = new PDO($config->dsn(), $config->user ?: null, $config->password ?: null, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ]);

        if ($config->driver === 'sqlite') {
            $pdo->exec('PRAGMA foreign_keys = ON');
            $pdo->exec('PRAGMA busy_timeout = 5000');
        } else {
            $pdo->exec("SET time_zone = '+00:00'");
        }

        return new self($pdo, $config->driver);
    }

    /** @param array<string|int, mixed> $params */
    public function execute(string $sql, array $params = []): \PDOStatement
    {
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);

        return $stmt;
    }

    /**
     * @param array<string|int, mixed> $params
     * @return list<array<string, mixed>>
     */
    public function fetchAll(string $sql, array $params = []): array
    {
        return $this->execute($sql, $params)->fetchAll();
    }

    /**
     * @param array<string|int, mixed> $params
     * @return array<string, mixed>|null
     */
    public function fetchOne(string $sql, array $params = []): ?array
    {
        $row = $this->execute($sql, $params)->fetch();

        return $row === false ? null : $row;
    }

    public function lastInsertId(): int
    {
        return (int) $this->pdo->lastInsertId();
    }

    public static function formatDate(\DateTimeInterface $date): string
    {
        return \DateTimeImmutable::createFromInterface($date)
            ->setTimezone(new \DateTimeZone('UTC'))
            ->format(self::DATE_FORMAT);
    }

    public static function parseDate(?string $value): ?\DateTimeImmutable
    {
        if ($value === null || $value === '') {
            return null;
        }

        return \DateTimeImmutable::createFromFormat(self::DATE_FORMAT, $value, new \DateTimeZone('UTC')) ?: null;
    }
}
