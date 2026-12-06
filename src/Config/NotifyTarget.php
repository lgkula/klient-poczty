<?php

declare(strict_types=1);

namespace Poczta\Config;

/**
 * Sposób wysyłania powiadomień dla skrzynki:
 *  - "separate"     – osobny mail dla tej skrzynki,
 *  - "group:<nazwa>" – wspólny mail z innymi skrzynkami z tej grupy.
 */
final readonly class NotifyTarget
{
    private function __construct(public ?string $group)
    {
    }

    public static function separate(): self
    {
        return new self(null);
    }

    public static function group(string $name): self
    {
        return new self($name);
    }

    public static function tryParse(string $value): ?self
    {
        $value = strtolower(trim($value));
        if ($value === 'separate') {
            return self::separate();
        }
        if (preg_match('/^group:([a-z0-9_-]+)$/', $value, $m)) {
            return self::group($m[1]);
        }

        return null;
    }

    public function isSeparate(): bool
    {
        return $this->group === null;
    }

    public function toString(): string
    {
        return $this->group === null ? 'separate' : 'group:' . $this->group;
    }
}
