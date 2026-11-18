<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use Doctrine\DBAL\Connection;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

final class AuthorSubscriptionTest extends WebTestCase
{
    public function testMutualSubscriptionsBecomeUniqueFriendsAndUnfollowingEndsFriendship(): void
    {
        $client = static::createClient();
        $db = static::getContainer()->get(Connection::class);
        $ids = [];
        $email = bin2hex(random_bytes(12)).'@example.org';
        try {
            foreach ([$email, bin2hex(random_bytes(12)).'@example.org', bin2hex(random_bytes(12)).'@example.org'] as $address) {
                $ids[] = (int) $db->fetchOne('INSERT INTO app_user (email, password, is_verified) VALUES (?, ?, true) RETURNING id', [$address, password_hash('correct horse battery staple', PASSWORD_DEFAULT)]);
            }
            $client->request('GET', '/api/me/friends');
            self::assertResponseStatusCodeSame(401);
            $client->request('POST', '/api/login', server: ['CONTENT_TYPE' => 'application/json'], content: json_encode(['email' => $email, 'password' => 'correct horse battery staple'], JSON_THROW_ON_ERROR));
            $client->request('GET', '/api/me');
            $headers = ['HTTP_X_CSRF_TOKEN' => json_decode((string) $client->getResponse()->getContent(), true, flags: JSON_THROW_ON_ERROR)['subscriptionCsrfToken']];
            $client->request('PUT', '/api/users/'.$ids[1].'/subscription', server: $headers);
            self::assertResponseIsSuccessful();
            self::assertFalse(json_decode((string) $client->getResponse()->getContent(), true, flags: JSON_THROW_ON_ERROR)['friends']);
            $client->request('GET', '/api/me/friends');
            self::assertSame([], json_decode((string) $client->getResponse()->getContent(), true, flags: JSON_THROW_ON_ERROR)['items']);
            foreach (array_slice($ids, 1) as $friend) {
                $db->insert('author_subscription', ['subscriber_id' => $friend, 'author_id' => $ids[0]]);
                for ($repeat = 0; $repeat < 2; ++$repeat) {
                    $client->request('PUT', '/api/users/'.$friend.'/subscription', server: $headers);
                    self::assertResponseIsSuccessful();
                    self::assertTrue(json_decode((string) $client->getResponse()->getContent(), true, flags: JSON_THROW_ON_ERROR)['friends']);
                }
                self::assertSame(2, (int) $db->fetchOne('SELECT COUNT(*) FROM author_subscription WHERE (subscriber_id = ? AND author_id = ?) OR (subscriber_id = ? AND author_id = ?)', [$ids[0], $friend, $friend, $ids[0]]));
            }
            $client->request('GET', '/api/users/'.$ids[1].'/subscription');
            $relation = json_decode((string) $client->getResponse()->getContent(), true, flags: JSON_THROW_ON_ERROR);
            self::assertSame(['subscribed' => true, 'followsYou' => true, 'friends' => true], $relation);
            $client->request('GET', '/api/me/friends?limit=1');
            self::assertResponseIsSuccessful();
            $page = json_decode((string) $client->getResponse()->getContent(), true, flags: JSON_THROW_ON_ERROR);
            self::assertSame([$ids[2]], array_column($page['items'], 'id'));
            self::assertArrayNotHasKey('email', $page['items'][0]);
            $client->request('GET', '/api/me/friends?limit=1&before='.$page['nextBefore']);
            $next = json_decode((string) $client->getResponse()->getContent(), true, flags: JSON_THROW_ON_ERROR);
            self::assertSame([$ids[1]], array_column($next['items'], 'id'));
            self::assertNull($next['nextBefore']);
            $client->request('GET', '/api/me/friends?limit=0');
            self::assertResponseStatusCodeSame(400);
            $client->request('DELETE', '/api/users/'.$ids[1].'/subscription', server: $headers);
            self::assertSame(['subscribed' => false, 'followsYou' => true, 'friends' => false], json_decode((string) $client->getResponse()->getContent(), true, flags: JSON_THROW_ON_ERROR));
            // Losing the reverse subscription must also end the friendship.
            $db->delete('author_subscription', ['subscriber_id' => $ids[2], 'author_id' => $ids[0]]);
            $client->request('GET', '/api/users/'.$ids[2].'/subscription');
            self::assertSame(['subscribed' => true, 'followsYou' => false, 'friends' => false], json_decode((string) $client->getResponse()->getContent(), true, flags: JSON_THROW_ON_ERROR));
            $client->request('GET', '/api/me/friends');
            self::assertSame([], json_decode((string) $client->getResponse()->getContent(), true, flags: JSON_THROW_ON_ERROR)['items']);
        } finally {
            foreach ($ids as $id) $db->delete('app_user', ['id' => $id]);
        }
    }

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
