<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use Doctrine\DBAL\Connection;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

final class RegistrationControllerTest extends WebTestCase
{
    public function testRegistrationStoresAHashedPasswordAndRejectsDuplicates(): void
    {
        $client = static::createClient();
        $db = static::getContainer()->get(Connection::class);
        $email = 'registration-test@example.org';
        $db->executeStatement('DELETE FROM app_user WHERE email = ?', [$email]);

        try {
            $body = json_encode(['email' => $email, 'password' => 'correct horse battery staple'], JSON_THROW_ON_ERROR);
            $client->request('POST', '/api/register', server: ['CONTENT_TYPE' => 'application/json'], content: $body);
            self::assertResponseStatusCodeSame(201);
            $data = json_decode((string) $client->getResponse()->getContent(), true, flags: JSON_THROW_ON_ERROR);
            self::assertSame($email, $data['email']);
            self::assertArrayNotHasKey('password', $data);
            $hash = $db->fetchOne('SELECT password FROM app_user WHERE email = ?', [$email]);
            self::assertIsString($hash);
            self::assertTrue(password_verify('correct horse battery staple', $hash));

            $client->request('POST', '/api/register', server: ['CONTENT_TYPE' => 'application/json'], content: $body);
            self::assertResponseStatusCodeSame(409);
        } finally {
            $db->executeStatement('DELETE FROM app_user WHERE email = ?', [$email]);
        }
    }

    public function testInvalidRequestIsRejected(): void
    {
        $client = static::createClient();
        $client->request('POST', '/api/register', server: ['CONTENT_TYPE' => 'application/json'], content: '{"email":"bad","password":"short"}');
        self::assertResponseStatusCodeSame(422);
    }

    public function testMalformedJsonIsRejected(): void
    {
        $client = static::createClient();
        $client->request('POST', '/api/register', server: ['CONTENT_TYPE' => 'application/json'], content: '{');
        self::assertResponseStatusCodeSame(400);
    }
}
