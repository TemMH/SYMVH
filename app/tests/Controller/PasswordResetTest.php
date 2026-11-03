<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use Doctrine\DBAL\Connection;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mailer\Exception\TransportException;
use Symfony\Component\Mailer\Envelope;
use Symfony\Component\Mime\Email;
use Symfony\Component\Mime\RawMessage;

final class PasswordResetTest extends WebTestCase
{
    public function testMailFailureKeepsPreviousResetToken(): void
    {
        $client = static::createClient();
        $client->setServerParameter('REMOTE_ADDR', '2001:db8:'.bin2hex(random_bytes(2)).':'.bin2hex(random_bytes(2)).'::1');
        $mailer = new class implements MailerInterface {
            public function send(RawMessage $message, ?Envelope $envelope = null): void
            {
                throw new TransportException('Test mail failure');
            }
        };
        static::getContainer()->set(MailerInterface::class, $mailer);
        $db = static::getContainer()->get(Connection::class);
        $email = bin2hex(random_bytes(8)).'@example.org';
        $previousHash = hash('sha256', bin2hex(random_bytes(32)));
        $db->insert('app_user', ['email' => $email, 'password' => password_hash('old password long enough', PASSWORD_DEFAULT), 'is_verified' => true, 'password_reset_token_hash' => $previousHash, 'password_reset_expires_at' => '2099-01-01 00:00:00']);
        try {
            $client->request('POST', '/api/password-reset/request', server: ['CONTENT_TYPE' => 'application/json'], content: json_encode(['email' => $email], JSON_THROW_ON_ERROR));
            self::assertResponseStatusCodeSame(202);
            self::assertSame($previousHash, $db->fetchOne('SELECT password_reset_token_hash FROM app_user WHERE email = ?', [$email]));
        } finally {
            $db->executeStatement('DELETE FROM app_user WHERE email = ?', [$email]);
        }
    }

    public function testRequestsFromOneIpAreLimitedAcrossAddresses(): void
    {
        $client = static::createClient();
        $ip = '2001:db8:'.bin2hex(random_bytes(2)).':'.bin2hex(random_bytes(2)).'::1';
        for ($i = 0; $i < 21; ++$i) {
            $email = bin2hex(random_bytes(12)).'@example.org';
            $client->request('POST', '/api/password-reset/request', server: ['CONTENT_TYPE' => 'application/json', 'REMOTE_ADDR' => $ip], content: json_encode(['email' => $email], JSON_THROW_ON_ERROR));
            self::assertResponseStatusCodeSame($i < 20 ? 202 : 429);
        }
    }

    public function testUnknownAccountAndExpiredToken(): void
    {
        $client = static::createClient();
        $client->setServerParameter('REMOTE_ADDR', '2001:db8:'.bin2hex(random_bytes(2)).':'.bin2hex(random_bytes(2)).'::1');
        $db = static::getContainer()->get(Connection::class);
        $email = bin2hex(random_bytes(8)).'@example.org';
        $client->request('POST', '/api/password-reset/request', server: ['CONTENT_TYPE' => 'application/json'], content: json_encode(['email' => $email], JSON_THROW_ON_ERROR));
        self::assertResponseStatusCodeSame(202);
        $token = bin2hex(random_bytes(32));
        $db->insert('app_user', ['email' => $email, 'password' => password_hash('old password long enough', PASSWORD_DEFAULT), 'is_verified' => true, 'password_reset_token_hash' => hash('sha256', $token), 'password_reset_expires_at' => '2000-01-01 00:00:00']);
        try {
            $client->request('POST', '/api/password-reset/confirm', server: ['CONTENT_TYPE' => 'application/json'], content: json_encode(['token' => $token, 'password' => 'new password long enough'], JSON_THROW_ON_ERROR));
            self::assertResponseStatusCodeSame(400);
            self::assertTrue(password_verify('old password long enough', (string) $db->fetchOne('SELECT password FROM app_user WHERE email = ?', [$email])));
        } finally {
            $db->executeStatement('DELETE FROM app_user WHERE email = ?', [$email]);
        }
    }

    public function testResetIsSingleUseAndChangesPassword(): void
    {
        $client = static::createClient();
        $client->setServerParameter('REMOTE_ADDR', '2001:db8:'.bin2hex(random_bytes(2)).':'.bin2hex(random_bytes(2)).'::1');
        $client->disableReboot();
        $mailer = new class implements MailerInterface {
            public array $messages = [];
            public function send(RawMessage $message, ?Envelope $envelope = null): void
            {
                if (!$message instanceof Email) { throw new \LogicException('Expected email'); }
                $this->messages[] = $message;
            }
        };
        static::getContainer()->set(MailerInterface::class, $mailer);
        $db = static::getContainer()->get(Connection::class);
        $email = bin2hex(random_bytes(8)).'@example.org';
        $db->insert('app_user', ['email' => $email, 'password' => password_hash('old password long enough', PASSWORD_DEFAULT), 'is_verified' => true]);
        try {
            $client->request('POST', '/api/password-reset/request', server: ['CONTENT_TYPE' => 'application/json'], content: json_encode(['email' => $email], JSON_THROW_ON_ERROR));
            self::assertResponseStatusCodeSame(202);
            self::assertCount(1, $mailer->messages);
            self::assertSame(1, preg_match('/token=([a-f0-9]{64})/', (string) $mailer->messages[0]->getTextBody(), $matches));
            $firstToken = $matches[1];
            $client->request('POST', '/api/password-reset/request', server: ['CONTENT_TYPE' => 'application/json'], content: json_encode(['email' => $email], JSON_THROW_ON_ERROR));
            self::assertResponseStatusCodeSame(202);
            self::assertCount(2, $mailer->messages);
            self::assertSame(1, preg_match('/token=([a-f0-9]{64})/', (string) $mailer->messages[1]->getTextBody(), $matches));
            $client->request('POST', '/api/password-reset/request', server: ['CONTENT_TYPE' => 'application/json'], content: json_encode(['email' => $email], JSON_THROW_ON_ERROR));
            self::assertResponseStatusCodeSame(202);
            self::assertCount(3, $mailer->messages);
            self::assertSame(1, preg_match('/token=([a-f0-9]{64})/', (string) $mailer->messages[2]->getTextBody(), $matches));
            $client->request('POST', '/api/password-reset/request', server: ['CONTENT_TYPE' => 'application/json'], content: json_encode(['email' => $email], JSON_THROW_ON_ERROR));
            self::assertResponseStatusCodeSame(202);
            self::assertCount(3, $mailer->messages);
            $oldBody = json_encode(['token' => $firstToken, 'password' => 'new password long enough'], JSON_THROW_ON_ERROR);
            $client->request('POST', '/api/password-reset/confirm', server: ['CONTENT_TYPE' => 'application/json'], content: $oldBody);
            self::assertResponseStatusCodeSame(400);
            $body = json_encode(['token' => $matches[1], 'password' => 'new password long enough'], JSON_THROW_ON_ERROR);
            $client->request('POST', '/api/password-reset/confirm', server: ['CONTENT_TYPE' => 'application/json'], content: $body);
            self::assertResponseIsSuccessful();
            self::assertTrue(password_verify('new password long enough', (string) $db->fetchOne('SELECT password FROM app_user WHERE email = ?', [$email])));
            $client->request('POST', '/api/password-reset/confirm', server: ['CONTENT_TYPE' => 'application/json'], content: $body);
            self::assertResponseStatusCodeSame(400);
            $client->request('POST', '/api/login', server: ['CONTENT_TYPE' => 'application/json', 'REMOTE_ADDR' => '192.0.2.80'], content: json_encode(['email' => $email, 'password' => 'old password long enough'], JSON_THROW_ON_ERROR));
            self::assertResponseStatusCodeSame(401);
            $client->request('POST', '/api/login', server: ['CONTENT_TYPE' => 'application/json', 'REMOTE_ADDR' => '192.0.2.80'], content: json_encode(['email' => $email, 'password' => 'new password long enough'], JSON_THROW_ON_ERROR));
            self::assertResponseIsSuccessful();
        } finally {
            $db->executeStatement('DELETE FROM app_user WHERE email = ?', [$email]);
        }
    }
}
