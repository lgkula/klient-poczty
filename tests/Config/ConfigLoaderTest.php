<?php

declare(strict_types=1);

namespace Poczta\Tests\Config;

use PHPUnit\Framework\TestCase;
use Poczta\Config\ConfigException;
use Poczta\Config\ConfigLoader;
use Poczta\Config\Encryption;

final class ConfigLoaderTest extends TestCase
{
    /** @return array<string, string> */
    private function baseEnv(array $overrides = []): array
    {
        return array_merge([
            'NOTIFY_TO' => 'glowna@example.com',
            'SMTP_HOST' => 'smtp.example.com',
            'SMTP_USER' => 'powiadomienia@example.com',
            'SMTP_PASSWORD' => 'secret',
            'DB_DRIVER' => 'sqlite',
            'DB_PATH' => ':memory:',
            'UI_USER' => 'admin',
            'UI_PASSWORD_HASH' => password_hash('x', PASSWORD_DEFAULT),
            'MAILBOXES' => 'praca',
            'MAILBOX_PRACA_HOST' => 'imap.example.com',
            'MAILBOX_PRACA_USER' => 'a@cd.pl',
            'MAILBOX_PRACA_PASSWORD' => 'secret',
        ], $overrides);
    }

    /** @return list<string> */
    private function errorsFor(array $env): array
    {
        try {
            ConfigLoader::fromArray($env);
        } catch (ConfigException $e) {
            return $e->errors;
        }
        self::fail('Oczekiwano ConfigException');
    }

    public function testDefaults(): void
    {
        $config = ConfigLoader::fromArray($this->baseEnv());

        self::assertSame('Europe/Warsaw', $config->timezone->getName());
        self::assertSame('18:00', $config->defaultCheckTime->format());
        self::assertSame('group:default', $config->notifyDefault->toString());
        self::assertSame('powiadomienia@example.com', $config->smtp->fromAddress);
        self::assertSame(587, $config->smtp->port);

        $mb = $config->mailbox('praca');
        self::assertSame(993, $mb->port);
        self::assertSame(Encryption::Ssl, $mb->encryption);
        self::assertSame('a@cd.pl', $mb->address);
        self::assertSame('a', $mb->localPart());
        self::assertSame(['INBOX'], $mb->folders);
        self::assertSame('auto', $mb->spamFolder);
        self::assertSame('18:00', $mb->checkTime->format());
        self::assertSame([], $mb->extraTimes);
        self::assertSame('group:default', $mb->notify->toString());
    }

    public function testMailboxOverrides(): void
    {
        $config = ConfigLoader::fromArray($this->baseEnv([
            'DEFAULT_CHECK_TIME' => '19:30',
            'NOTIFY_DEFAULT' => 'separate',
            'MAILBOXES' => 'praca, Sklep',
            'MAILBOX_PRACA_CHECK_TIME' => '20:00',
            'MAILBOX_PRACA_EXTRA_TIMES' => '13:00, 9:05',
            'MAILBOX_PRACA_SPAM' => 'INBOX.Junk',
            'MAILBOX_PRACA_NOTIFY' => 'group:Prywatne',
            'MAILBOX_SKLEP_HOST' => 'imap.sklep.pl',
            'MAILBOX_SKLEP_ENCRYPTION' => 'tls',
            'MAILBOX_SKLEP_USER' => 'sklep',
            'MAILBOX_SKLEP_ADDRESS' => 'sklep@sklep.pl',
            'MAILBOX_SKLEP_PASSWORD' => 'x',
            'MAILBOX_SKLEP_SPAM' => 'none',
        ]));

        self::assertSame(['praca', 'sklep'], array_keys($config->mailboxes));

        $praca = $config->mailbox('praca');
        self::assertSame(['09:05', '13:00', '20:00'], array_map(fn ($t) => $t->format(), $praca->allTimes()));
        self::assertSame('INBOX.Junk', $praca->spamFolder);
        self::assertSame('prywatne', $praca->notify->group);

        $sklep = $config->mailbox('sklep');
        self::assertSame(Encryption::StartTls, $sklep->encryption);
        self::assertSame(143, $sklep->port);
        self::assertSame('19:30', $sklep->checkTime->format());
        self::assertNull($sklep->spamFolder);
        self::assertTrue($sklep->notify->isSeparate());
        self::assertSame('sklep', $sklep->localPart());
    }

    public function testCollectsAllErrors(): void
    {
        $errors = $this->errorsFor($this->baseEnv([
            'NOTIFY_TO' => 'nie-email',
            'DEFAULT_CHECK_TIME' => '25:00',
            'UI_PASSWORD_HASH' => 'jawne-haslo',
            'MAILBOX_PRACA_HOST' => '',
            'MAILBOX_PRACA_EXTRA_TIMES' => '08:00,09:00,10:00',
            'MAILBOX_PRACA_NOTIFY' => 'razem',
        ]));

        $joined = implode("\n", $errors);
        self::assertStringContainsString('NOTIFY_TO', $joined);
        self::assertStringContainsString('DEFAULT_CHECK_TIME', $joined);
        self::assertStringContainsString('UI_PASSWORD_HASH', $joined);
        self::assertStringContainsString('MAILBOX_PRACA_HOST', $joined);
        self::assertStringContainsString('najwyżej 2', $joined);
        self::assertStringContainsString('MAILBOX_PRACA_NOTIFY', $joined);
    }

    public function testRejectsDuplicateExtraTime(): void
    {
        $errors = $this->errorsFor($this->baseEnv(['MAILBOX_PRACA_EXTRA_TIMES' => '18:00']));

        self::assertStringContainsString('powtarza się', implode("\n", $errors));
    }

    public function testRequiresAddressWhenLoginIsNotEmail(): void
    {
        $errors = $this->errorsFor($this->baseEnv(['MAILBOX_PRACA_USER' => 'login123']));

        self::assertStringContainsString('MAILBOX_PRACA_ADDRESS', implode("\n", $errors));
    }

    public function testRejectsInvalidMailboxKeyAndDuplicates(): void
    {
        $errors = $this->errorsFor($this->baseEnv(['MAILBOXES' => 'praca,praca,zła-nazwa']));

        $joined = implode("\n", $errors);
        self::assertStringContainsString('więcej niż raz', $joined);
        self::assertStringContainsString('niedozwolona nazwa', $joined);
    }

    public function testReadsDotEnvFileWithBcryptHash(): void
    {
        $dir = sys_get_temp_dir() . '/poczta-test-' . bin2hex(random_bytes(4));
        mkdir($dir);
        $hash = password_hash('tajne', PASSWORD_DEFAULT);
        $lines = [];
        foreach ($this->baseEnv(['UI_PASSWORD_HASH' => $hash]) as $k => $v) {
            $lines[] = "$k='$v'";
        }
        file_put_contents($dir . '/.env', implode("\n", $lines));

        try {
            $config = ConfigLoader::fromDirectory($dir);
            self::assertSame($hash, $config->uiPasswordHash);
            self::assertTrue(password_verify('tajne', $config->uiPasswordHash));
        } finally {
            unlink($dir . '/.env');
            rmdir($dir);
        }
    }
}
