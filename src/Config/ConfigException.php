<?php

declare(strict_types=1);

namespace Poczta\Config;

/**
 * Błąd konfiguracji. Zbiera wszystkie znalezione problemy naraz,
 * żeby można je było poprawić w .env za jednym podejściem.
 */
final class ConfigException extends \RuntimeException
{
    /** @param list<string> $errors */
    public function __construct(public readonly array $errors)
    {
        parent::__construct("Błędna konfiguracja (.env):\n - " . implode("\n - ", $errors));
    }
}
