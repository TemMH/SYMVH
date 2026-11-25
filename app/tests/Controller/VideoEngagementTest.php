<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use Doctrine\DBAL\Connection;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;

final class VideoEngagementTest extends WebTestCase
{
    /** @phpstan-impure
     * @return array<string, mixed>
     */
    private function payload(KernelBrowser $client): array
    {
        return json_decode((string) $client->getResponse()->getContent(), true, flags: JSON_THROW_ON_ERROR);
    }

    private function ageViewToken(KernelBrowser $client, string $token, int $seconds): void
    {
        $session = $client->getRequest()->getSession();
        $pending = $session->get('view_challenges');
        $pending[hash('sha256', $token)]['started'] = microtime(true) - $seconds;
        $session->set('view_challenges', $pending);
        $session->save();
    }

    private function startView(KernelBrowser $client, int $id): string
    {
        $client->request('POST', '/api/catalog/videos/'.$id.'/views/start');
        self::assertResponseStatusCodeSame(201);
        return $this->payload($client)['token'];
    }

    private function confirmView(KernelBrowser $client, int $id, string $token): void
    {
        $client->request('POST', '/api/catalog/videos/'.$id.'/views', server: ['CONTENT_TYPE' => 'application/json'], content: json_encode(['token' => $token], JSON_THROW_ON_ERROR));
    }

    public function testCommentsCanBePagedInBothOrders(): void
    {
        $client = static::createClient();
        $db = static::getContainer()->get(Connection::class);
        $email = bin2hex(random_bytes(12)).'@example.org';
        $db->insert('app_user', ['email' => $email, 'password' => 'fixture', 'is_verified' => true]);
        $author = (int) $db->fetchOne('SELECT id FROM app_user WHERE email = ?', [$email]);

        try {
            $video = (int) $db->fetchOne("INSERT INTO video (owner_id, title, stored_filename, status, is_public) VALUES (?, 'Video', ?, 'ready', true) RETURNING id", [$author, bin2hex(random_bytes(16)).'.bin']);
            $ids = [];
            for ($index = 0; $index < 22; ++$index) {
                $ids[] = (int) $db->fetchOne('INSERT INTO video_comment (video_id, author_id, body, created_at) VALUES (?, ?, ?, CURRENT_TIMESTAMP) RETURNING id', [$video, $author, 'Comment '.$index]);
            }
            $url = '/api/catalog/videos/'.$video.'/comments';
            foreach ([
                [$url, 'before', 'nextBefore', array_reverse($ids)],
                [$url.'?sort=oldest', 'after', 'nextAfter', $ids],
            ] as [$firstPage, $parameter, $nextField, $expected]) {
                $client->request('GET', $firstPage);
                self::assertResponseIsSuccessful();
                $page = $this->payload($client);
                self::assertSame(array_slice($expected, 0, 20), array_column($page['items'], 'id'));
                self::assertSame($expected[19], $page[$nextField]);

                $separator = $parameter === 'after' ? '&' : '?';
                $client->request('GET', $firstPage.$separator.$parameter.'='.$page[$nextField]);
                self::assertResponseIsSuccessful();
                $page = $this->payload($client);
                self::assertSame(array_slice($expected, 20), array_column($page['items'], 'id'));
                self::assertNull($page[$nextField]);
            }
        } finally {
            $db->executeStatement('DELETE FROM video WHERE owner_id = ?', [$author]);
            $db->executeStatement('DELETE FROM app_user WHERE id = ?', [$author]);
        }
    }

    public function testViewsLikesAndCommentsRespectVisibilityAndPermissions(): void
    {
        $client = static::createClient();
        $db = static::getContainer()->get(Connection::class);
        $owners = [];
        $emails = [];
        try {
            for ($i = 0; $i < 3; ++$i) {
                $emails[] = bin2hex(random_bytes(12)).'@example.org';
                $db->insert('app_user', ['email' => $emails[$i], 'password' => password_hash('correct horse battery staple', PASSWORD_DEFAULT), 'is_verified' => true]);
                $owners[] = (int) $db->fetchOne('SELECT id FROM app_user WHERE email = ?', [$emails[$i]]);
            }
            $filename = bin2hex(random_bytes(16)).'.bin';
            $db->insert('video', ['owner_id' => $owners[0], 'title' => 'Video', 'stored_filename' => $filename, 'status' => 'ready', 'is_public' => 'true']);
            $id = (int) $db->fetchOne('SELECT id FROM video WHERE stored_filename = ?', [$filename]);
            $otherFilename = bin2hex(random_bytes(16)).'.bin';
            $db->insert('video', ['owner_id' => $owners[1], 'title' => 'Another video', 'stored_filename' => $otherFilename, 'status' => 'ready', 'duration_seconds' => 1, 'is_public' => 'true']);
            $otherVideoId = (int) $db->fetchOne('SELECT id FROM video WHERE stored_filename = ?', [$otherFilename]);
            $limiter = static::getContainer()->get('limiter.video_view_ip');
            self::assertInstanceOf(RateLimiterFactoryInterface::class, $limiter);
            $ipLimiter = $limiter->create('198.51.100.23');
            $ipLimiter->reset();
            $ipLimiter->consume(300);
            $client->request('POST', '/api/catalog/videos/'.$id.'/views/start', server: ['REMOTE_ADDR' => '198.51.100.23']);
            self::assertResponseStatusCodeSame(429);
            $ipLimiter->reset();
            $client->request('POST', '/api/catalog/videos/'.$id.'/views');
            self::assertResponseStatusCodeSame(400);
            $token = $this->startView($client, $id);
            $this->confirmView($client, $otherVideoId, $token);
            self::assertResponseStatusCodeSame(400);
            $shortToken = $this->startView($client, $otherVideoId);
            $this->ageViewToken($client, $shortToken, 1);
            $this->confirmView($client, $otherVideoId, $shortToken);
            self::assertResponseIsSuccessful();
            self::assertSame(1, $this->payload($client)['views']);
            $this->confirmView($client, $id, $token);
            self::assertResponseStatusCodeSame(425);
            $this->ageViewToken($client, $token, 11);
            $this->confirmView($client, $id, $token);
            self::assertResponseIsSuccessful();
            self::assertSame(1, $this->payload($client)['views']);
            $this->confirmView($client, $id, $token);
            self::assertResponseStatusCodeSame(400);
            $token = $this->startView($client, $id);
            $this->ageViewToken($client, $token, 11);
            $this->confirmView($client, $id, $token);
            self::assertSame(1, $this->payload($client)['views']);
            $db->executeStatement("UPDATE video_viewer SET viewed_at = viewed_at - INTERVAL '9 days' WHERE video_id = ?", [$id]);
            $token = $this->startView($client, $id);
            $this->ageViewToken($client, $token, 11);
            $this->confirmView($client, $id, $token);
            self::assertSame(1, $this->payload($client)['views']);
            $db->executeStatement("UPDATE video_viewer SET viewed_at = viewed_at - INTERVAL '2 days' WHERE video_id = ?", [$id]);
            $token = $this->startView($client, $id);
            $this->ageViewToken($client, $token, 11);
            $this->confirmView($client, $id, $token);
            self::assertSame(2, $this->payload($client)['views']);
            $token = $this->startView($client, $id);
            $this->ageViewToken($client, $token, 1801);
            $this->confirmView($client, $id, $token);
            self::assertResponseStatusCodeSame(400);
            $token = $this->startView($client, $id);
            $this->ageViewToken($client, $token, 11);
            $client->restart();
            $this->confirmView($client, $id, $token);
            self::assertResponseStatusCodeSame(400);
            $client->request('PUT', '/api/catalog/videos/'.$id.'/likes');
            self::assertResponseStatusCodeSame(401);
            $client->request('POST', '/api/catalog/videos/'.$id.'/comments');
            self::assertResponseStatusCodeSame(401);
            $client->request('POST', '/api/login', server: ['CONTENT_TYPE' => 'application/json'], content: json_encode(['email' => $emails[1], 'password' => 'correct horse battery staple'], JSON_THROW_ON_ERROR));
            self::assertResponseIsSuccessful();
            $client->request('GET', '/api/me');
            $token = $this->payload($client)['videoCsrfToken'];
            $headers = ['CONTENT_TYPE' => 'application/json', 'HTTP_X_CSRF_TOKEN' => $token];
            $accountView = $this->startView($client, $id);
            $this->ageViewToken($client, $accountView, 11);
            $this->confirmView($client, $id, $accountView);
            self::assertSame(3, $this->payload($client)['views']);
            $client->restart();
            $client->request('POST', '/api/login', server: ['CONTENT_TYPE' => 'application/json'], content: json_encode(['email' => $emails[1], 'password' => 'correct horse battery staple'], JSON_THROW_ON_ERROR));
            $client->request('GET', '/api/me');
            $headers = ['CONTENT_TYPE' => 'application/json', 'HTTP_X_CSRF_TOKEN' => $this->payload($client)['videoCsrfToken']];
            $accountView = $this->startView($client, $id);
            $this->ageViewToken($client, $accountView, 11);
            $this->confirmView($client, $id, $accountView);
            self::assertSame(3, $this->payload($client)['views']);
            $client->request('PUT', '/api/catalog/videos/'.$id.'/likes');
            self::assertResponseStatusCodeSame(403);
            for ($i = 0; $i < 2; ++$i) {
                $client->request('PUT', '/api/catalog/videos/'.$id.'/likes', server: $headers);
                self::assertSame(['count' => 1, 'liked' => true], $this->payload($client));
            }
            $client->request('POST', '/api/catalog/videos/'.$id.'/comments', server: $headers, content: '{"body":"  "}');
            self::assertResponseStatusCodeSame(422);
            $client->request('POST', '/api/catalog/videos/'.$id.'/comments', server: $headers, content: '{"body":"Hello"}');
            self::assertResponseStatusCodeSame(201);
            $created = $this->payload($client);
            $client->request('GET', '/api/catalog/videos/'.$id.'/comments');
            $comments = $this->payload($client);
            self::assertSame('Hello', $comments['items'][0]['body']);
            self::assertSame(['created' => true, 'comment' => $comments['items'][0]], $created);
            $commentId = $comments['items'][0]['id'];
            $client->request('DELETE', '/api/catalog/videos/'.$id.'/likes', server: $headers);
            self::assertSame(['count' => 0, 'liked' => false], $this->payload($client));
            $client->restart();
            $client->request('POST', '/api/login', server: ['CONTENT_TYPE' => 'application/json'], content: json_encode(['email' => $emails[2], 'password' => 'correct horse battery staple'], JSON_THROW_ON_ERROR));
            $client->request('GET', '/api/me');
            $otherToken = $this->payload($client)['videoCsrfToken'];
            $client->request('DELETE', '/api/catalog/videos/'.$id.'/comments/'.$commentId, server: ['HTTP_X_CSRF_TOKEN' => $otherToken]);
            self::assertResponseStatusCodeSame(404);
            $client->restart();
            $client->request('POST', '/api/login', server: ['CONTENT_TYPE' => 'application/json'], content: json_encode(['email' => $emails[0], 'password' => 'correct horse battery staple'], JSON_THROW_ON_ERROR));
            $client->request('GET', '/api/me');
            $ownerToken = $this->payload($client)['videoCsrfToken'];
            $client->request('GET', '/api/me/studio');
            self::assertSame(3, $this->payload($client)['viewCount']);
            $client->request('DELETE', '/api/catalog/videos/'.$id.'/comments/'.$commentId, server: ['HTTP_X_CSRF_TOKEN' => $ownerToken]);
            self::assertResponseIsSuccessful();
            $db->executeStatement('UPDATE video SET is_public = false WHERE id = ?', [$id]);
            $client->request('GET', '/api/catalog/videos/'.$id.'/comments');
            self::assertResponseStatusCodeSame(404);
            $client->request('POST', '/api/catalog/videos/'.$id.'/views');
            self::assertResponseStatusCodeSame(404);
        } finally {
            foreach ($owners as $owner) {
                $db->executeStatement('DELETE FROM video WHERE owner_id = ?', [$owner]);
                $db->executeStatement('DELETE FROM app_user WHERE id = ?', [$owner]);
            }
        }
    }
}
