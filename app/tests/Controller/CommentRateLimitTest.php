<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use Doctrine\DBAL\Connection;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;

final class CommentRateLimitTest extends WebTestCase
{
    public function testCommentLimitIsPerAccountAndDoesNotSaveRejectedComments(): void
    {
        $client = static::createClient();
        $db = static::getContainer()->get(Connection::class);
        $owners = [];
        $emails = [];
        $ipFactory = static::getContainer()->get('limiter.video_comment_ip');
        self::assertInstanceOf(RateLimiterFactoryInterface::class, $ipFactory);
        $ipLimiter = $ipFactory->create('198.51.100.42');
        $ipLimiter->reset();
        try {
            for ($i = 0; $i < 2; ++$i) {
                $emails[] = bin2hex(random_bytes(12)).'@example.org';
                $db->insert('app_user', ['email' => $emails[$i], 'password' => password_hash('correct horse battery staple', PASSWORD_DEFAULT), 'is_verified' => true]);
                $owners[] = (int) $db->fetchOne('SELECT id FROM app_user WHERE email = ?', [$emails[$i]]);
            }
            $filename = bin2hex(random_bytes(16)).'.bin';
            $db->insert('video', ['owner_id' => $owners[0], 'title' => 'Video', 'stored_filename' => $filename, 'status' => 'ready', 'is_public' => 'true']);
            $id = (int) $db->fetchOne('SELECT id FROM video WHERE stored_filename = ?', [$filename]);
            $client->request('POST', '/api/login', server: ['CONTENT_TYPE' => 'application/json'], content: json_encode(['email' => $emails[0], 'password' => 'correct horse battery staple'], JSON_THROW_ON_ERROR));
            $client->request('GET', '/api/me');
            $me = json_decode((string) $client->getResponse()->getContent(), true, flags: JSON_THROW_ON_ERROR);
            $headers = ['CONTENT_TYPE' => 'application/json', 'HTTP_X_CSRF_TOKEN' => $me['videoCsrfToken'], 'REMOTE_ADDR' => '198.51.100.42'];
            for ($i = 0; $i < 3; ++$i) {
                $client->request('POST', '/api/catalog/videos/'.$id.'/comments', server: $headers, content: '{"body":"Test"}');
                self::assertResponseStatusCodeSame(201);
            }
            $client->request('POST', '/api/catalog/videos/'.$id.'/comments', server: $headers, content: '{"body":"Blocked"}');
            self::assertResponseStatusCodeSame(429);
            self::assertTrue($client->getResponse()->headers->has('Retry-After'));
            self::assertSame(3, (int) $db->fetchOne('SELECT COUNT(*) FROM video_comment WHERE video_id = ?', [$id]));
            $client->restart();
            $client->request('POST', '/api/login', server: ['CONTENT_TYPE' => 'application/json'], content: json_encode(['email' => $emails[1], 'password' => 'correct horse battery staple'], JSON_THROW_ON_ERROR));
            $client->request('GET', '/api/me');
            $me = json_decode((string) $client->getResponse()->getContent(), true, flags: JSON_THROW_ON_ERROR);
            $headers['HTTP_X_CSRF_TOKEN'] = $me['videoCsrfToken'];
            $client->request('POST', '/api/catalog/videos/'.$id.'/comments', server: $headers, content: '{"body":"Another user"}');
            self::assertResponseStatusCodeSame(201);
            $ipLimiter->reset();
            $ipLimiter->consume(5);
            $client->request('POST', '/api/catalog/videos/'.$id.'/comments', server: $headers, content: '{"body":"Blocked by IP"}');
            self::assertResponseStatusCodeSame(429);
            self::assertSame(4, (int) $db->fetchOne('SELECT COUNT(*) FROM video_comment WHERE video_id = ?', [$id]));
        } finally {
            $ipLimiter->reset();
            foreach ($owners as $owner) {
                $db->executeStatement('DELETE FROM video WHERE owner_id = ?', [$owner]);
                $db->executeStatement('DELETE FROM app_user WHERE id = ?', [$owner]);
            }
        }
    }
}
