<?php

declare(strict_types=1);

namespace Poczta\Config;

final readonly class MailboxConfig
{
    /**
     * @param list<string> $folders     foldery sprawdzane zawsze (domyślnie INBOX)
     * @param string|null  $spamFolder  'auto' = wykryj folder \Junk, null = nie sprawdzaj spamu, inna wartość = nazwa folderu
     * @param list<Time>   $extraTimes  maks. 2 dodatkowe godziny sprawdzenia
     */
    public function __construct(
        public string $key,
        public string $host,
        public int $port,
        public Encryption $encryption,
        public bool $validateCert,
        public string $user,
        public string $password,
        public string $address,
        public array $folders,
        public ?string $spamFolder,
        public Time $checkTime,
        public array $extraTimes,
        public NotifyTarget $notify,
    ) {
    }

    /** Wszystkie godziny sprawdzeń posortowane rosnąco. */
    public function allTimes(): array
    {
        $times = [$this->checkTime, ...$this->extraTimes];
        usort($times, fn (Time $a, Time $b) => [$a->hour, $a->minute] <=> [$b->hour, $b->minute]);

        return $times;
    }

    /** Część adresu przed "@" – używana w tytule osobnego powiadomienia. */
    public function localPart(): string
    {
        $at = strrpos($this->address, '@');

        return $at === false ? $this->address : substr($this->address, 0, $at);
    }
}
