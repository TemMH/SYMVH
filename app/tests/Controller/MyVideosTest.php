<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use Doctrine\DBAL\Connection;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

final class MyVideosTest extends WebTestCase
{
    public function testOnlyOwnerCanListOwnVideosWithPagination(): void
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
            $ids = [];
            foreach ([[$owners[0], 'ready', false], [$owners[0], 'failed', false], [$owners[1], 'ready', true]] as [$owner, $status, $public]) {
                $filename = bin2hex(random_bytes(16)).'.bin';
                $db->insert('video', ['owner_id' => $owner, 'title' => 'Test video', 'stored_filename' => $filename, 'status' => $status, 'is_public' => $public ? 'true' : 'false']);
                $ids[] = (int) $db->fetchOne('SELECT id FROM video WHERE stored_filename = ?', [$filename]);
            }
            $client->request('GET', '/api/me/videos');
            self::assertResponseStatusCodeSame(401);
            $client->request('GET', '/api/me/studio');
            self::assertResponseStatusCodeSame(401);
            $db->insert('author_subscription', ['subscriber_id' => $owners[1], 'author_id' => $owners[0]]);
            $client->request('POST', '/api/login', server: ['CONTENT_TYPE' => 'application/json'], content: json_encode(['email' => $emails[0], 'password' => 'correct horse battery staple'], JSON_THROW_ON_ERROR));
            self::assertResponseIsSuccessful();
            $client->request('GET', '/api/me/studio');
            self::assertResponseIsSuccessful();
            $studio = json_decode((string) $client->getResponse()->getContent(), true, flags: JSON_THROW_ON_ERROR);
            self::assertSame(2, $studio['videoCount']);
            self::assertSame(0, $studio['publishedCount']);
            self::assertSame(1, $studio['failedCount']);
            self::assertSame(1, $studio['subscriberCount']);
            $client->request('GET', '/api/me/videos?limit=1');
            self::assertResponseIsSuccessful();
            $first = json_decode((string) $client->getResponse()->getContent(), true, flags: JSON_THROW_ON_ERROR);
            self::assertSame($ids[1], $first['items'][0]['id']);
            self::assertSame('failed', $first['items'][0]['status']);
            self::assertSame($ids[1], $first['nextBefore']);
            $client->request('GET', '/api/me/videos?limit=1&before='.$first['nextBefore']);
            $second = json_decode((string) $client->getResponse()->getContent(), true, flags: JSON_THROW_ON_ERROR);
            self::assertSame($ids[0], $second['items'][0]['id']);
            self::assertFalse($second['items'][0]['isPublic']);
            self::assertNull($second['nextBefore']);
            $client->request('GET', '/api/me/videos?limit=0');
            self::assertResponseStatusCodeSame(400);
            $client->request('GET', '/api/videos/'.$ids[2]);
            self::assertResponseStatusCodeSame(404);
        } finally {
            if (count($owners) === 2) {
                $db->executeStatement('DELETE FROM author_subscription WHERE subscriber_id = ? AND author_id = ?', [$owners[1], $owners[0]]);
            }
            foreach ($owners as $owner) {
                $db->executeStatement('DELETE FROM video WHERE owner_id = ?', [$owner]);
                $db->executeStatement('DELETE FROM app_user WHERE id = ?', [$owner]);
            }
        }
    }
}
