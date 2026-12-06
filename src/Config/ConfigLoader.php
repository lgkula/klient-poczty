<?php

declare(strict_types=1);

namespace Poczta\Config;

use Dotenv\Dotenv;

/**
 * Buduje AppConfig ze zmiennych środowiskowych (.env).
 * Waliduje całość i zgłasza wszystkie błędy naraz (ConfigException).
 */
final class ConfigLoader
{
    public const MAX_EXTRA_TIMES = 2;

    /** @var list<string> */
    private array $errors = [];

    /** @param array<string, string> $env */
    private function __construct(private readonly array $env)
    {
    }

    /** Wczytuje plik .env z podanego katalogu (jeśli istnieje) i buduje konfigurację. */
    public static function fromDirectory(string $dir): AppConfig
    {
        $env = is_file($dir . '/.env') ? Dotenv::parse((string) file_get_contents($dir . '/.env')) : [];
        // Prawdziwe zmienne środowiskowe mają pierwszeństwo przed plikiem.
        foreach (getenv() as $name => $value) {
            $env[$name] = $value;
        }

        return self::fromArray(array_map(fn ($v) => (string) $v, $env));
    }

    /** @param array<string, string> $env */
    public static function fromArray(array $env): AppConfig
    {
        return (new self($env))->build();
    }

    private function build(): AppConfig
    {
        $timezone = $this->timezone('TIMEZONE', 'Europe/Warsaw');
        $defaultTime = $this->time('DEFAULT_CHECK_TIME', '18:00');
        $notifyDefault = $this->notifyTarget('NOTIFY_DEFAULT', 'group:default');

        $config = new AppConfig(
            timezone: $timezone,
            defaultCheckTime: $defaultTime,
            notifyTo: $this->email('NOTIFY_TO'),
            notifyDefault: $notifyDefault,
            subjectPrefix: $this->string('NOTIFY_SUBJECT_PREFIX', '[Poczta]'),
            maxMessagesInNotification: $this->int('NOTIFY_MAX_MESSAGES', 50, min: 1),
            errorAlertIntervalHours: $this->int('ERROR_ALERT_INTERVAL_HOURS', 24, min: 1),
            smtp: $this->smtp(),
            database: $this->database(),
            uiUser: $this->required('UI_USER'),
            uiPasswordHash: $this->passwordHash('UI_PASSWORD_HASH'),
            mailboxes: $this->mailboxes($defaultTime, $notifyDefault),
        );

        if ($this->errors !== []) {
            throw new ConfigException($this->errors);
        }

        return $config;
    }

    private function smtp(): SmtpConfig
    {
        $encryption = $this->encryption('SMTP_ENCRYPTION', 'starttls');

        return new SmtpConfig(
            host: $this->required('SMTP_HOST'),
            port: $this->int('SMTP_PORT', $encryption === Encryption::Ssl ? 465 : 587, min: 1, max: 65535),
            encryption: $encryption,
            user: $this->required('SMTP_USER'),
            password: $this->required('SMTP_PASSWORD'),
            fromAddress: $this->email('SMTP_FROM', $this->value('SMTP_USER') ?? ''),
            fromName: $this->string('SMTP_FROM_NAME', 'Poczta - monitor'),
        );
    }

    private function database(): DatabaseConfig
    {
        $driver = strtolower($this->string('DB_DRIVER', 'mysql'));

        return match ($driver) {
            'mysql', 'mariadb' => new DatabaseConfig(
                driver: 'mysql',
                host: $this->string('DB_HOST', 'localhost'),
                port: $this->int('DB_PORT', 3306, min: 1, max: 65535),
                name: $this->required('DB_NAME'),
                user: $this->required('DB_USER'),
                password: $this->string('DB_PASSWORD', ''),
            ),
            'sqlite' => new DatabaseConfig(driver: 'sqlite', path: $this->required('DB_PATH')),
            default => $this->fail("DB_DRIVER: nieznany sterownik \"$driver\" (dozwolone: mysql, sqlite)", new DatabaseConfig('sqlite')),
        };
    }

    /** @return array<string, MailboxConfig> */
    private function mailboxes(Time $defaultTime, NotifyTarget $notifyDefault): array
    {
        $list = $this->value('MAILBOXES');
        if ($list === null) {
            $this->errors[] = 'MAILBOXES: brak listy skrzynek (np. MAILBOXES=praca,sklep)';

            return [];
        }

        $mailboxes = [];
        foreach ($this->csv($list) as $key) {
            $key = strtolower($key);
            if (!preg_match('/^[a-z0-9_]+$/', $key)) {
                $this->errors[] = "MAILBOXES: niedozwolona nazwa skrzynki \"$key\" (tylko litery a-z, cyfry i _)";
                continue;
            }
            if (isset($mailboxes[$key])) {
                $this->errors[] = "MAILBOXES: skrzynka \"$key\" podana więcej niż raz";
                continue;
            }
            $mailboxes[$key] = $this->mailbox($key, $defaultTime, $notifyDefault);
        }

        if ($mailboxes === [] && $this->errors === []) {
            $this->errors[] = 'MAILBOXES: lista skrzynek jest pusta';
        }

        return $mailboxes;
    }

    private function mailbox(string $key, Time $defaultTime, NotifyTarget $notifyDefault): MailboxConfig
    {
        $p = 'MAILBOX_' . strtoupper($key) . '_';
        $encryption = $this->encryption($p . 'ENCRYPTION', 'ssl');
        $user = $this->required($p . 'USER');

        $address = $this->value($p . 'ADDRESS') ?? $user;
        if ($user !== '' && !str_contains($address, '@')) {
            $this->errors[] = "{$p}ADDRESS: login \"$user\" nie jest adresem e-mail – podaj adres skrzynki w {$p}ADDRESS";
        }

        $checkTime = $this->value($p . 'CHECK_TIME') !== null ? $this->time($p . 'CHECK_TIME', '') : $defaultTime;

        $extraTimes = [];
        foreach ($this->csv($this->value($p . 'EXTRA_TIMES') ?? '') as $raw) {
            $time = Time::tryParse($raw);
            if ($time === null) {
                $this->errors[] = "{$p}EXTRA_TIMES: \"$raw\" nie jest godziną w formacie HH:MM";
                continue;
            }
            foreach ([$checkTime, ...$extraTimes] as $existing) {
                if ($existing->equals($time)) {
                    $this->errors[] = "{$p}EXTRA_TIMES: godzina {$time->format()} powtarza się";
                    continue 2;
                }
            }
            $extraTimes[] = $time;
        }
        if (count($extraTimes) > self::MAX_EXTRA_TIMES) {
            $this->errors[] = "{$p}EXTRA_TIMES: można podać najwyżej " . self::MAX_EXTRA_TIMES . ' dodatkowe godziny';
        }

        $spam = $this->string($p . 'SPAM', 'auto');
        $spamFolder = match (strtolower($spam)) {
            'auto' => 'auto',
            'none', 'off', 'no', '' => null,
            default => $spam,
        };

        return new MailboxConfig(
            key: $key,
            host: $this->required($p . 'HOST'),
            port: $this->int($p . 'PORT', $encryption === Encryption::Ssl ? 993 : 143, min: 1, max: 65535),
            encryption: $encryption,
            validateCert: $this->bool($p . 'VALIDATE_CERT', true),
            user: $user,
            password: $this->required($p . 'PASSWORD'),
            address: $address,
            folders: $this->csv($this->value($p . 'FOLDERS') ?? 'INBOX'),
            spamFolder: $spamFolder,
            checkTime: $checkTime,
            extraTimes: $extraTimes,
            notify: $this->value($p . 'NOTIFY') !== null ? $this->notifyTarget($p . 'NOTIFY', '') : $notifyDefault,
        );
    }

    // ---- pomocnicze -------------------------------------------------------

    private function value(string $name): ?string
    {
        $value = $this->env[$name] ?? null;
        if ($value === null) {
            return null;
        }
        $value = trim($value);

        return $value === '' ? null : $value;
    }

    private function string(string $name, string $default): string
    {
        return $this->value($name) ?? $default;
    }

    private function required(string $name): string
    {
        $value = $this->value($name);
        if ($value === null) {
            $this->errors[] = "$name: wartość wymagana";

            return '';
        }

        return $value;
    }

    private function int(string $name, int $default, int $min = PHP_INT_MIN, int $max = PHP_INT_MAX): int
    {
        $value = $this->value($name);
        if ($value === null) {
            return $default;
        }
        if (!preg_match('/^\d+$/', $value) || (int) $value < $min || (int) $value > $max) {
            return $this->fail("$name: \"$value\" nie jest liczbą z zakresu $min–$max", $default);
        }

        return (int) $value;
    }

    private function bool(string $name, bool $default): bool
    {
        $value = $this->value($name);
        if ($value === null) {
            return $default;
        }

        return match (strtolower($value)) {
            '1', 'true', 'yes', 'on', 'tak' => true,
            '0', 'false', 'no', 'off', 'nie' => false,
            default => $this->fail("$name: \"$value\" nie jest wartością logiczną (true/false)", $default),
        };
    }

    private function time(string $name, string $default): Time
    {
        $raw = $this->value($name) ?? $default;
        $time = Time::tryParse($raw);
        if ($time === null) {
            return $this->fail("$name: \"$raw\" nie jest godziną w formacie HH:MM", Time::tryParse('00:00'));
        }

        return $time;
    }

    private function timezone(string $name, string $default): \DateTimeZone
    {
        $raw = $this->value($name) ?? $default;
        try {
            return new \DateTimeZone($raw);
        } catch (\Exception) {
            return $this->fail("$name: nieznana strefa czasowa \"$raw\"", new \DateTimeZone('UTC'));
        }
    }

    private function email(string $name, string $default = ''): string
    {
        $value = $this->value($name) ?? $default;
        if ($value === '') {
            return $this->fail("$name: wartość wymagana", '');
        }
        if (filter_var($value, FILTER_VALIDATE_EMAIL) === false) {
            return $this->fail("$name: \"$value\" nie jest poprawnym adresem e-mail", $value);
        }

        return $value;
    }

    private function encryption(string $name, string $default): Encryption
    {
        $raw = strtolower($this->value($name) ?? $default);
        $raw = $raw === 'tls' ? 'starttls' : $raw;

        return Encryption::tryFrom($raw)
            ?? $this->fail("$name: \"$raw\" – dozwolone wartości: ssl, starttls, none", Encryption::Ssl);
    }

    private function notifyTarget(string $name, string $default): NotifyTarget
    {
        $raw = $this->value($name) ?? $default;

        return NotifyTarget::tryParse($raw)
            ?? $this->fail("$name: \"$raw\" – dozwolone wartości: separate albo group:<nazwa>", NotifyTarget::separate());
    }

    private function passwordHash(string $name): string
    {
        $value = $this->required($name);
        if ($value !== '' && password_get_info($value)['algo'] === null) {
            $this->errors[] = "$name: to nie jest hash hasła – wygeneruj go poleceniem: php bin/poczta password:hash";
        }

        return $value;
    }

    /** @return list<string> */
    private function csv(string $value): array
    {
        return array_values(array_filter(array_map('trim', explode(',', $value)), fn ($v) => $v !== ''));
    }

    /**
     * @template T
     * @param T $fallback
     * @return T
     */
    private function fail(string $error, mixed $fallback): mixed
    {
        $this->errors[] = $error;

        return $fallback;
    }
}
