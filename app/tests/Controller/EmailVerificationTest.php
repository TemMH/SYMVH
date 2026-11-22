<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use Doctrine\DBAL\Connection;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Mailer\Envelope;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\Email;
use Symfony\Component\Mime\RawMessage;

final class EmailVerificationTest extends WebTestCase
{
    public function testDemoRegistrationAllowsLoginWithoutSendingMail(): void
    {
        $previousDemoMode = $_ENV['DEMO_MODE'] ?? null;
        $_ENV['DEMO_MODE'] = '1';
        try {
            $client = static::createClient();
            $client->disableReboot();
            $mailer = new RecordingMailer();
            static::getContainer()->set(MailerInterface::class, $mailer);
            $db = static::getContainer()->get(Connection::class);
            $email = 'demo-'.bin2hex(random_bytes(8)).'@example.org';
            $body = json_encode(['email' => $email, 'password' => 'correct horse battery staple'], JSON_THROW_ON_ERROR);
            $server = ['CONTENT_TYPE' => 'application/json'];

            $client->request('POST', '/api/register', server: $server, content: $body);
            self::assertResponseStatusCodeSame(201);
            $data = json_decode((string) $client->getResponse()->getContent(), true, flags: JSON_THROW_ON_ERROR);
            self::assertFalse($data['emailVerificationRequired']);
            self::assertSame([], $mailer->messages);
            $account = $db->fetchAssociative('SELECT CAST(is_verified AS INT) AS verified, verification_token_hash FROM app_user WHERE email = ?', [$email]);
            self::assertIsArray($account);
            self::assertSame(0, (int) $account['verified']);
            self::assertNull($account['verification_token_hash']);

            $client->request('POST', '/api/login', server: $server, content: $body);
            self::assertResponseIsSuccessful();
            foreach (['/api/password-reset/request', '/api/password-reset/confirm', '/api/verification-email/resend'] as $path) {
                $client->request('POST', $path, server: $server, content: $body);
                self::assertResponseStatusCodeSame(403);
            }
        } finally {
            if (isset($db, $email)) {
                $db->delete('app_user', ['email' => $email]);
            }
            if ($previousDemoMode === null) {
                unset($_ENV['DEMO_MODE']);
            } else {
                $_ENV['DEMO_MODE'] = $previousDemoMode;
            }
        }
    }

    public function testRegistrationSendsSingleUseVerificationLink(): void
    {
        $client = static::createClient();
        $mailer = new RecordingMailer();
        static::getContainer()->set(MailerInterface::class, $mailer);
        $db = static::getContainer()->get(Connection::class);
        $email = 'verification-test@example.org';
        $db->executeStatement('DELETE FROM app_user WHERE email = ?', [$email]);

        try {
            $body = json_encode(['email' => $email, 'password' => 'correct horse battery staple'], JSON_THROW_ON_ERROR);
            $client->request('POST', '/api/register', server: ['CONTENT_TYPE' => 'application/json'], content: $body);
            self::assertResponseStatusCodeSame(201);
            self::assertCount(1, $mailer->messages);
            $message = $mailer->messages[0];
            self::assertSame($email, $message->getTo()[0]->getAddress());
            self::assertSame(1, preg_match('~https?://[^\s]+~', (string) $message->getTextBody(), $matches));
            $url = $matches[0];
            self::assertSame(0, (int) $db->fetchOne('SELECT CAST(is_verified AS INT) FROM app_user WHERE email = ?', [$email]));

            $client->request('GET', $url);
            self::assertResponseIsSuccessful();
            self::assertSame(1, (int) $db->fetchOne('SELECT CAST(is_verified AS INT) FROM app_user WHERE email = ?', [$email]));
            $client->request('GET', $url);
            self::assertResponseStatusCodeSame(400);
        } finally {
            $db->executeStatement('DELETE FROM app_user WHERE email = ?', [$email]);
        }
    }

    public function testInvalidTokenIsRejected(): void
    {
        $client = static::createClient();
        $client->request('GET', '/api/verify-email?token=invalid');
        self::assertResponseStatusCodeSame(400);
    }

    public function testResendDoesNotDiscloseUnknownAccounts(): void
    {
        $client = static::createClient();
        $body = json_encode(['email' => 'no-such-account@example.org'], JSON_THROW_ON_ERROR);
        $client->request('POST', '/api/verification-email/resend', server: ['CONTENT_TYPE' => 'application/json'], content: $body);
        self::assertResponseStatusCodeSame(202);
    }

    public function testExpiredLinkIsRejected(): void
    {
        $client = static::createClient();
        $mailer = new RecordingMailer();
        static::getContainer()->set(MailerInterface::class, $mailer);
        $db = static::getContainer()->get(Connection::class);
        $email = 'expired-verification-test@example.org';
        $db->executeStatement('DELETE FROM app_user WHERE email = ?', [$email]);

        try {
            $body = json_encode(['email' => $email, 'password' => 'correct horse battery staple'], JSON_THROW_ON_ERROR);
            $client->request('POST', '/api/register', server: ['CONTENT_TYPE' => 'application/json'], content: $body);
            self::assertResponseStatusCodeSame(201);
            self::assertSame(1, preg_match('~https?://[^\s]+~', (string) $mailer->messages[0]->getTextBody(), $matches));
            $db->executeStatement("UPDATE app_user SET verification_expires_at = '2000-01-01 00:00:00' WHERE email = ?", [$email]);
            $client->request('GET', $matches[0]);
            self::assertResponseStatusCodeSame(400);
            self::assertSame(0, (int) $db->fetchOne('SELECT CAST(is_verified AS INT) FROM app_user WHERE email = ?', [$email]));
        } finally {
            $db->executeStatement('DELETE FROM app_user WHERE email = ?', [$email]);
        }
    }

    public function testMailFailureDoesNotLeaveAnUnusableAccount(): void
    {
        $client = static::createClient();
        $mailer = new RecordingMailer();
        $mailer->fail = true;
        static::getContainer()->set(MailerInterface::class, $mailer);
        $db = static::getContainer()->get(Connection::class);
        $email = 'mail-failure-test@example.org';
        $db->executeStatement('DELETE FROM app_user WHERE email = ?', [$email]);

        try {
            $body = json_encode(['email' => $email, 'password' => 'correct horse battery staple'], JSON_THROW_ON_ERROR);
            $client->request('POST', '/api/register', server: ['CONTENT_TYPE' => 'application/json'], content: $body);
            self::assertResponseStatusCodeSame(503);
            self::assertSame(0, (int) $db->fetchOne('SELECT COUNT(*) FROM app_user WHERE email = ?', [$email]));
        } finally {
            $db->executeStatement('DELETE FROM app_user WHERE email = ?', [$email]);
        }
    }

    public function testResendingInvalidatesOldLink(): void
    {
        $client = static::createClient();
        $client->disableReboot();
        $mailer = new RecordingMailer();
        static::getContainer()->set(MailerInterface::class, $mailer);
        $db = static::getContainer()->get(Connection::class);
        $email = 'resend-verification-test@example.org';
        $db->executeStatement('DELETE FROM app_user WHERE email = ?', [$email]);

        try {
            $body = json_encode(['email' => $email, 'password' => 'correct horse battery staple'], JSON_THROW_ON_ERROR);
            $client->request('POST', '/api/register', server: ['CONTENT_TYPE' => 'application/json'], content: $body);
            self::assertResponseStatusCodeSame(201);
            self::assertSame(1, preg_match('~https?://[^\s]+~', (string) $mailer->messages[0]->getTextBody(), $first));
            $client->request('POST', '/api/verification-email/resend', server: ['CONTENT_TYPE' => 'application/json'], content: json_encode(['email' => $email], JSON_THROW_ON_ERROR));
            self::assertResponseStatusCodeSame(202);
            self::assertCount(2, $mailer->messages);
            self::assertSame(1, preg_match('~https?://[^\s]+~', (string) $mailer->messages[1]->getTextBody(), $second));
            $client->request('GET', $first[0]);
            self::assertResponseStatusCodeSame(400);
            $client->request('GET', $second[0]);
            self::assertResponseIsSuccessful();
        } finally {
            $db->executeStatement('DELETE FROM app_user WHERE email = ?', [$email]);
        }
    }
}

final class RecordingMailer implements MailerInterface
{
    /** @var list<Email> */
    public array $messages = [];
    public bool $fail = false;

    public function send(RawMessage $message, ?Envelope $envelope = null): void
    {
        if ($this->fail) {
            throw new \Symfony\Component\Mailer\Exception\TransportException('Test mail failure');
        }
        if (!$message instanceof Email) {
            throw new \LogicException('Expected an email');
        }
        $this->messages[] = $message;
    }
}
