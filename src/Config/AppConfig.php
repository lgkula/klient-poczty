<?php

declare(strict_types=1);

namespace Poczta\Config;

final readonly class AppConfig
{
    /** @param array<string, MailboxConfig> $mailboxes klucz => konfiguracja, w kolejności z MAILBOXES */
    public function __construct(
        public \DateTimeZone $timezone,
        public Time $defaultCheckTime,
        public string $notifyTo,
        public NotifyTarget $notifyDefault,
        public string $subjectPrefix,
        public int $maxMessagesInNotification,
        public int $errorAlertIntervalHours,
        public SmtpConfig $smtp,
        public DatabaseConfig $database,
        public string $uiUser,
        public string $uiPasswordHash,
        public array $mailboxes,
    ) {
    }

    public function mailbox(string $key): MailboxConfig
    {
        return $this->mailboxes[$key] ?? throw new \OutOfBoundsException("Nieznana skrzynka: $key");
    }
}
