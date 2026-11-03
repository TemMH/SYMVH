<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Doctrine\DBAL\Connection;

final class LoginThrottlingTest extends WebTestCase
{
    public function testRepeatedInvalidLoginsAreLimited(): void
    {
        $client = static::createClient();
        $db = static::getContainer()->get(Connection::class);
        $email = bin2hex(random_bytes(12)).'@example.org';
        $db->insert('app_user', ['email' => $email, 'password' => password_hash('correct horse battery staple', PASSWORD_DEFAULT), 'is_verified' => true]);
        $body = json_encode(['email' => $email, 'password' => 'wrong password'], JSON_THROW_ON_ERROR);

        try {
            for ($i = 0; $i < 5; ++$i) {
                $client->request('POST', '/api/login', server: ['CONTENT_TYPE' => 'application/json', 'REMOTE_ADDR' => '192.0.2.40'], content: $body);
                self::assertResponseStatusCodeSame(401);
            }

            $correctBody = json_encode(['email' => $email, 'password' => 'correct horse battery staple'], JSON_THROW_ON_ERROR);
            $client->request('POST', '/api/login', server: ['CONTENT_TYPE' => 'application/json', 'REMOTE_ADDR' => '192.0.2.40'], content: $correctBody);
            self::assertResponseStatusCodeSame(401);
            self::assertStringContainsString('Too many failed login attempts', (string) $client->getResponse()->getContent());
            $client->request('GET', '/api/me');
            self::assertResponseStatusCodeSame(401);
        } finally {
            $db->executeStatement('DELETE FROM app_user WHERE email = ?', [$email]);
        }
    }
}
