<?php

declare(strict_types=1);

namespace Poczta\Config;

final readonly class SmtpConfig
{
    public function __construct(
        public string $host,
        public int $port,
        public Encryption $encryption,
        public string $user,
        public string $password,
        public string $fromAddress,
        public string $fromName,
    ) {
    }
}
