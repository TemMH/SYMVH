<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use Doctrine\DBAL\Connection;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

final class LoginControllerTest extends WebTestCase
{
    public function testVerifiedUserCanLogInAndLogOut(): void
    {
        $client = static::createClient();
        $db = static::getContainer()->get(Connection::class);
        $email = 'login-test@example.org';
        $db->executeStatement('DELETE FROM app_user WHERE email = ?', [$email]);
        $db->insert('app_user', ['email' => $email, 'password' => password_hash('correct horse battery staple', PASSWORD_DEFAULT), 'is_verified' => true]);

        try {
            $client->request('GET', '/api/me');
            self::assertResponseStatusCodeSame(401);

            $client->request('POST', '/api/login', server: ['CONTENT_TYPE' => 'application/json'], content: json_encode(['email' => $email, 'password' => 'correct horse battery staple'], JSON_THROW_ON_ERROR));
            self::assertResponseIsSuccessful();
            $client->request('GET', '/api/me');
            self::assertResponseIsSuccessful();
            $data = json_decode((string) $client->getResponse()->getContent(), true, flags: JSON_THROW_ON_ERROR);
            self::assertSame($email, $data['email']);

            $client->request('POST', '/api/logout');
            self::assertResponseStatusCodeSame(403);
            $client->request('POST', '/api/logout', server: ['HTTP_X_CSRF_TOKEN' => $data['csrfToken']]);
            self::assertResponseIsSuccessful();
            $client->request('GET', '/api/me');
            self::assertResponseStatusCodeSame(401);
        } finally {
            $db->executeStatement('DELETE FROM app_user WHERE email = ?', [$email]);
        }
    }

    public function testInvalidCredentialsAndUnverifiedEmailCannotLogIn(): void
    {
        $client = static::createClient();
        $db = static::getContainer()->get(Connection::class);
        $email = 'unverified-login-test@example.org';
        $db->executeStatement('DELETE FROM app_user WHERE email = ?', [$email]);
        $db->insert('app_user', ['email' => $email, 'password' => password_hash('correct horse battery staple', PASSWORD_DEFAULT), 'is_verified' => 'false']);

        try {
            foreach ([[$email, 'wrong password'], [$email, 'correct horse battery staple'], ['missing@example.org', 'correct horse battery staple']] as [$address, $password]) {
                $client->request('POST', '/api/login', server: ['CONTENT_TYPE' => 'application/json'], content: json_encode(['email' => $address, 'password' => $password], JSON_THROW_ON_ERROR));
                self::assertResponseStatusCodeSame(401);
                $client->request('GET', '/api/me');
                self::assertResponseStatusCodeSame(401);
            }
        } finally {
            $db->executeStatement('DELETE FROM app_user WHERE email = ?', [$email]);
        }
    }
}
