<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use Doctrine\DBAL\Connection;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

final class SubscriptionFeedTest extends WebTestCase
{
    public function testFeedIsPrivateAndOnlyShowsCurrentPublicVideosFromFollowedAuthors(): void
    {
        $client = static::createClient();
        $db = static::getContainer()->get(Connection::class);
        $users = [];
        $videos = [];
        $email = bin2hex(random_bytes(12)).'@example.org';
        try {
            foreach ([$email, bin2hex(random_bytes(12)).'@example.org', bin2hex(random_bytes(12)).'@example.org'] as $address) {
                $users[] = (int) $db->fetchOne('INSERT INTO app_user (email, password, is_verified) VALUES (?, ?, true) RETURNING id', [$address, password_hash('correct horse battery staple', PASSWORD_DEFAULT)]);
            }
            $db->insert('author_subscription', ['subscriber_id' => $users[0], 'author_id' => $users[1]]);
            foreach ([[$users[1], true, 'ready', null], [$users[1], true, 'ready', null], [$users[1], false, 'ready', null], [$users[1], true, 'queued', null], [$users[1], true, 'ready', '2026-01-01'], [$users[2], true, 'ready', null]] as [$owner, $public, $status, $hidden]) {
                $videos[] = (int) $db->fetchOne('INSERT INTO video (owner_id, title, stored_filename, status, is_public, moderated_at) VALUES (?, ?, ?, ?, ?, ?) RETURNING id', [$owner, 'Feed video', bin2hex(random_bytes(16)).'.bin', $status, $public ? 'true' : 'false', $hidden]);
            }
            // Publication order differs from upload order.
            foreach (array_reverse($videos) as $video) $db->insert('video_publication', ['video_id' => $video]);
            $client->request('GET', '/api/me/feed');
            self::assertResponseStatusCodeSame(401);
            $client->request('POST', '/api/login', server: ['CONTENT_TYPE' => 'application/json'], content: json_encode(['email' => $email, 'password' => 'correct horse battery staple'], JSON_THROW_ON_ERROR));
            self::assertResponseIsSuccessful();
            $client->request('GET', '/api/me/feed?limit=1');
            self::assertResponseIsSuccessful();
            $first = json_decode((string) $client->getResponse()->getContent(), true, flags: JSON_THROW_ON_ERROR);
            self::assertSame([$videos[0]], array_column($first['items'], 'id'));
            self::assertNotNull($first['nextBefore']);
            self::assertArrayNotHasKey('email', $first['items'][0]['author']);
            self::assertStringContainsString('private', $client->getResponse()->headers->get('Cache-Control'));
            $client->request('GET', '/api/me/feed?limit=1&before='.$first['nextBefore']);
            $second = json_decode((string) $client->getResponse()->getContent(), true, flags: JSON_THROW_ON_ERROR);
            self::assertSame([$videos[1]], array_column($second['items'], 'id'));
            self::assertNull($second['nextBefore']);
            foreach (['limit=0', 'limit=51', 'before=-1', 'before[]=1', 'before=9999999999999999999999'] as $invalid) {
                $client->request('GET', '/api/me/feed?'.$invalid);
                self::assertResponseStatusCodeSame(400);
            }
            $db->delete('author_subscription', ['subscriber_id' => $users[0]]);
            $client->request('GET', '/api/me/feed');
            self::assertSame([], json_decode((string) $client->getResponse()->getContent(), true, flags: JSON_THROW_ON_ERROR)['items']);
        } finally {
            foreach ($videos as $video) $db->delete('video', ['id' => $video]);
            foreach ($users as $user) $db->delete('app_user', ['id' => $user]);
        }
    }
}
