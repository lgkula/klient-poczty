<?php

declare(strict_types=1);

namespace Poczta\Config;

/** Godzina dnia w formacie HH:MM. */
final readonly class Time
{
    private function __construct(public int $hour, public int $minute)
    {
    }

    public static function tryParse(string $value): ?self
    {
        if (!preg_match('/^([01]?\d|2[0-3]):([0-5]\d)$/', trim($value), $m)) {
            return null;
        }

        return new self((int) $m[1], (int) $m[2]);
    }

    public function format(): string
    {
        return sprintf('%02d:%02d', $this->hour, $this->minute);
    }

    public function equals(self $other): bool
    {
        return $this->hour === $other->hour && $this->minute === $other->minute;
    }
}
