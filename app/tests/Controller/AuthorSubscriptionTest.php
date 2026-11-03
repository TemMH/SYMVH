<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use Doctrine\DBAL\Connection;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

final class AuthorSubscriptionTest extends WebTestCase
{
    public function testSubscriptionListPaginatesAndRejectsInvalidParameters(): void
    {
        $client = static::createClient();
        $db = static::getContainer()->get(Connection::class);
        $emails = [];
        $ids = [];
        try {
            for ($i = 0; $i < 3; ++$i) {
                $email = bin2hex(random_bytes(12)).'@example.org';
                $emails[] = $email;
                $db->insert('app_user', ['email' => $email, 'password' => password_hash('correct horse battery staple', PASSWORD_DEFAULT), 'is_verified' => true]);
                $ids[] = (int) $db->fetchOne('SELECT id FROM app_user WHERE email = ?', [$email]);
            }
            $db->insert('author_subscription', ['subscriber_id' => $ids[0], 'author_id' => $ids[1]]);
            $db->insert('author_subscription', ['subscriber_id' => $ids[0], 'author_id' => $ids[2]]);
            $client->request('POST', '/api/login', server: ['CONTENT_TYPE' => 'application/json'], content: json_encode(['email' => $emails[0], 'password' => 'correct horse battery staple'], JSON_THROW_ON_ERROR));
            self::assertResponseIsSuccessful();
            $client->request('GET', '/api/me/subscriptions?limit=1');
            self::assertResponseIsSuccessful();
            $first = json_decode((string) $client->getResponse()->getContent(), true, flags: JSON_THROW_ON_ERROR);
            self::assertSame($ids[2], $first['items'][0]['id']);
            self::assertSame($ids[2], $first['nextBefore']);
            $client->request('GET', '/api/me/subscriptions?limit=1&before='.$first['nextBefore']);
            self::assertResponseIsSuccessful();
            $second = json_decode((string) $client->getResponse()->getContent(), true, flags: JSON_THROW_ON_ERROR);
            self::assertSame($ids[1], $second['items'][0]['id']);
            self::assertNull($second['nextBefore']);
            $client->request('GET', '/api/me/subscriptions?limit=0');
            self::assertResponseStatusCodeSame(400);
        } finally {
            foreach ($emails as $email) {
                $db->executeStatement('DELETE FROM app_user WHERE email = ?', [$email]);
            }
        }
    }

    public function testFollowUnfollowAndPrivateSubscriptionList(): void
    {
        $client = static::createClient();
        $db = static::getContainer()->get(Connection::class);
        $reader = bin2hex(random_bytes(12)).'@example.org';
        $author = bin2hex(random_bytes(12)).'@example.org';
        foreach ([$reader, $author] as $email) {
            $db->insert('app_user', ['email' => $email, 'password' => password_hash('correct horse battery staple', PASSWORD_DEFAULT), 'is_verified' => true]);
        }
        $readerId = (int) $db->fetchOne('SELECT id FROM app_user WHERE email = ?', [$reader]);
        $authorId = (int) $db->fetchOne('SELECT id FROM app_user WHERE email = ?', [$author]);
        try {
            $client->request('PUT', '/api/users/'.$authorId.'/subscription');
            self::assertResponseStatusCodeSame(401);
            $client->request('GET', '/api/me/subscriptions');
            self::assertResponseStatusCodeSame(401);
            $client->request('POST', '/api/login', server: ['CONTENT_TYPE' => 'application/json'], content: json_encode(['email' => $reader, 'password' => 'correct horse battery staple'], JSON_THROW_ON_ERROR));
            self::assertResponseIsSuccessful();
            $client->request('GET', '/api/me');
            $me = json_decode((string) $client->getResponse()->getContent(), true, flags: JSON_THROW_ON_ERROR);
            $headers = ['HTTP_X_CSRF_TOKEN' => $me['subscriptionCsrfToken']];
            $client->request('PUT', '/api/users/'.$authorId.'/subscription');
            self::assertResponseStatusCodeSame(403);
            $client->request('PUT', '/api/users/'.$readerId.'/subscription', server: $headers);
            self::assertResponseStatusCodeSame(422);
            $client->request('PUT', '/api/users/2147483647/subscription', server: $headers);
            self::assertResponseStatusCodeSame(404);
            for ($i = 0; $i < 2; ++$i) {
                $client->request('PUT', '/api/users/'.$authorId.'/subscription', server: $headers);
                self::assertResponseIsSuccessful();
                self::assertTrue(json_decode((string) $client->getResponse()->getContent(), true, flags: JSON_THROW_ON_ERROR)['subscribed']);
            }
            $client->request('GET', '/api/users/'.$authorId.'/subscription');
            self::assertResponseIsSuccessful();
            self::assertTrue(json_decode((string) $client->getResponse()->getContent(), true, flags: JSON_THROW_ON_ERROR)['subscribed']);
            $client->request('GET', '/api/me/subscriptions');
            self::assertResponseIsSuccessful();
            $list = json_decode((string) $client->getResponse()->getContent(), true, flags: JSON_THROW_ON_ERROR);
            self::assertCount(1, $list['items']);
            self::assertSame($authorId, $list['items'][0]['id']);
            self::assertArrayNotHasKey('email', $list['items'][0]);
            $client->request('GET', '/api/users/'.$authorId.'/profile');
            self::assertSame(1, json_decode((string) $client->getResponse()->getContent(), true, flags: JSON_THROW_ON_ERROR)['subscriberCount']);
            for ($i = 0; $i < 2; ++$i) {
                $client->request('DELETE', '/api/users/'.$authorId.'/subscription', server: $headers);
                self::assertResponseIsSuccessful();
                self::assertFalse(json_decode((string) $client->getResponse()->getContent(), true, flags: JSON_THROW_ON_ERROR)['subscribed']);
            }
            $client->request('GET', '/api/me/subscriptions');
            self::assertSame([], json_decode((string) $client->getResponse()->getContent(), true, flags: JSON_THROW_ON_ERROR)['items']);
            $client->request('GET', '/api/users/'.$authorId.'/profile');
            self::assertSame(0, json_decode((string) $client->getResponse()->getContent(), true, flags: JSON_THROW_ON_ERROR)['subscriberCount']);
        } finally {
            if ($db->createSchemaManager()->tablesExist(['author_subscription'])) {
                $db->executeStatement('DELETE FROM author_subscription WHERE subscriber_id = ? OR author_id = ?', [$readerId, $authorId]);
            }
            $db->executeStatement('DELETE FROM app_user WHERE email IN (?, ?)', [$reader, $author]);
        }
    }
}
