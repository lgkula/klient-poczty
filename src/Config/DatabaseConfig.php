<?php

declare(strict_types=1);

namespace Poczta\Config;

final readonly class DatabaseConfig
{
    public function __construct(
        public string $driver, // 'mysql' (MariaDB) albo 'sqlite'
        public string $host = '',
        public int $port = 3306,
        public string $name = '',
        public string $user = '',
        public string $password = '',
        public string $path = '',
    ) {
    }

    public function dsn(): string
    {
        return match ($this->driver) {
            'mysql' => sprintf('mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4', $this->host, $this->port, $this->name),
            'sqlite' => 'sqlite:' . $this->path,
        };
    }
}
