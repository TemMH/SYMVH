<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use Doctrine\DBAL\Connection;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

final class VideoDetailsTest extends WebTestCase
{
    public function testOnlyOwnerCanUpdateValidDetails(): void
    {
        $client = static::createClient();
        $db = static::getContainer()->get(Connection::class);
        $emails = [bin2hex(random_bytes(12)).'@example.org', bin2hex(random_bytes(12)).'@example.org'];
        $owners = [];
        try {
            foreach ($emails as $email) {
                $db->insert('app_user', ['email' => $email, 'password' => password_hash('correct horse battery staple', PASSWORD_DEFAULT), 'is_verified' => true]);
                $owners[] = (int) $db->fetchOne('SELECT id FROM app_user WHERE email = ?', [$email]);
            }
            $filename = bin2hex(random_bytes(16)).'.bin';
            $db->insert('video', ['owner_id' => $owners[0], 'title' => 'Original', 'stored_filename' => $filename, 'status' => 'ready', 'is_public' => 'true']);
            $id = (int) $db->fetchOne('SELECT id FROM video WHERE stored_filename = ?', [$filename]);
            $body = json_encode(['title' => '  New title  ', 'description' => 'New description', 'category' => 'games'], JSON_THROW_ON_ERROR);
            $client->request('PATCH', '/api/videos/'.$id, server: ['CONTENT_TYPE' => 'application/json'], content: $body);
            self::assertResponseStatusCodeSame(401);
            $client->request('POST', '/api/login', server: ['CONTENT_TYPE' => 'application/json'], content: json_encode(['email' => $emails[1], 'password' => 'correct horse battery staple'], JSON_THROW_ON_ERROR));
            $client->request('GET', '/api/me');
            $other = json_decode((string) $client->getResponse()->getContent(), true, flags: JSON_THROW_ON_ERROR);
            $client->request('PATCH', '/api/videos/'.$id, server: ['CONTENT_TYPE' => 'application/json', 'HTTP_X_CSRF_TOKEN' => $other['videoCsrfToken']], content: $body);
            self::assertResponseStatusCodeSame(404);
            $client->restart();
            $client->request('POST', '/api/login', server: ['CONTENT_TYPE' => 'application/json'], content: json_encode(['email' => $emails[0], 'password' => 'correct horse battery staple'], JSON_THROW_ON_ERROR));
            $client->request('GET', '/api/me');
            $me = json_decode((string) $client->getResponse()->getContent(), true, flags: JSON_THROW_ON_ERROR);
            $client->request('PATCH', '/api/videos/'.$id, server: ['CONTENT_TYPE' => 'application/json'], content: $body);
            self::assertResponseStatusCodeSame(403);
            $headers = ['CONTENT_TYPE' => 'application/json', 'HTTP_X_CSRF_TOKEN' => $me['videoCsrfToken']];
            foreach (['{"title":" ","description":"","category":null}', '{"title":"Valid","description":"","category":"wrong"}', '{"title":"Valid","description":[],"category":null}', '{broken'] as $invalid) {
                $client->request('PATCH', '/api/videos/'.$id, server: $headers, content: $invalid);
                self::assertResponseStatusCodeSame($invalid === '{broken' ? 400 : 422);
            }
            $client->request('PATCH', '/api/videos/'.$id, server: $headers, content: $body);
            self::assertResponseIsSuccessful();
            $updated = json_decode((string) $client->getResponse()->getContent(), true, flags: JSON_THROW_ON_ERROR);
            self::assertSame('New title', $updated['title']);
            self::assertSame('New description', $updated['description']);
            self::assertSame('games', $updated['category']);
            self::assertTrue($updated['isPublic']);
            $client->restart();
            $client->request('GET', '/api/catalog/videos/'.$id);
            self::assertResponseIsSuccessful();
            $public = json_decode((string) $client->getResponse()->getContent(), true, flags: JSON_THROW_ON_ERROR);
            self::assertSame('New title', $public['title']);
            self::assertSame('games', $public['category']);
        } finally {
            foreach ($owners as $owner) {
                $db->executeStatement('DELETE FROM video WHERE owner_id = ?', [$owner]);
                $db->executeStatement('DELETE FROM app_user WHERE id = ?', [$owner]);
            }
        }
    }
}
