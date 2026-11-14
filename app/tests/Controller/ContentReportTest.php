<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use Doctrine\DBAL\Connection;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;

final class ContentReportTest extends WebTestCase
{
    public function testReportsAreUniquePerReporterAndContentAndSurviveCommentRemoval(): void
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
            $secondFilename = bin2hex(random_bytes(16)).'.bin';
            $db->insert('video', ['owner_id' => $owners[0], 'title' => 'Another video', 'stored_filename' => $secondFilename, 'status' => 'ready', 'is_public' => 'true']);
            $secondId = (int) $db->fetchOne('SELECT id FROM video WHERE stored_filename = ?', [$secondFilename]);
            $comments = [];
            foreach ([[$owners[0], 'First comment'], [$owners[0], 'Second comment'], [$owners[1], 'Own comment']] as [$author, $body]) {
                $comments[] = (int) $db->fetchOne('INSERT INTO video_comment (video_id, author_id, body, created_at) VALUES (?, ?, ?, CURRENT_TIMESTAMP) RETURNING id', [$id, $author, $body]);
            }
            $reason = '{"reason":"Harmful content"}';
            $videoUrl = '/api/catalog/videos/'.$id.'/reports';
            $commentUrl = '/api/catalog/videos/'.$id.'/comments/'.$comments[0].'/reports';
            $client->request('POST', $videoUrl, server: ['CONTENT_TYPE' => 'application/json'], content: $reason);
            self::assertResponseStatusCodeSame(401);
            $client->request('POST', '/api/login', server: ['CONTENT_TYPE' => 'application/json'], content: json_encode(['email' => $emails[1], 'password' => 'correct horse battery staple'], JSON_THROW_ON_ERROR));
            $client->request('GET', '/api/me');
            $me = json_decode((string) $client->getResponse()->getContent(), true, flags: JSON_THROW_ON_ERROR);
            $headers = ['CONTENT_TYPE' => 'application/json', 'HTTP_X_CSRF_TOKEN' => $me['videoCsrfToken']];
            $client->request('POST', '/api/catalog/videos/'.$secondId.'/reports', server: $headers, content: '{"category":"invalid"}');
            self::assertResponseStatusCodeSame(422);
            $client->request('POST', $videoUrl, server: ['CONTENT_TYPE' => 'application/json'], content: $reason);
            self::assertResponseStatusCodeSame(403);
            $client->request('POST', $videoUrl, server: $headers, content: '{"reason":" "}');
            self::assertResponseStatusCodeSame(422);
            $client->request('POST', $videoUrl, server: $headers, content: $reason);
            self::assertResponseStatusCodeSame(201);
            $client->request('POST', $videoUrl, server: $headers, content: $reason);
            self::assertResponseStatusCodeSame(409);
            $client->request('POST', '/api/catalog/videos/'.$secondId.'/reports', server: $headers, content: '{"category":"child_abuse"}');
            self::assertResponseStatusCodeSame(201);
            $saved = $db->fetchAssociative('SELECT category, reason FROM video_report WHERE reporter_id = ? AND video_id = ?', [$owners[1], $secondId]);
            self::assertSame('child_abuse', $saved['category']);
            self::assertSame('', $saved['reason']);
            $client->request('POST', $commentUrl, server: $headers, content: $reason);
            self::assertResponseStatusCodeSame(201);
            $client->request('POST', $commentUrl, server: $headers, content: $reason);
            self::assertResponseStatusCodeSame(409);
            $client->request('POST', '/api/catalog/videos/'.$id.'/comments/'.$comments[1].'/reports', server: $headers, content: $reason);
            self::assertResponseStatusCodeSame(201);
            $client->request('POST', '/api/catalog/videos/'.$id.'/comments/'.$comments[2].'/reports', server: $headers, content: $reason);
            self::assertResponseStatusCodeSame(422);
            $client->restart();
            $client->request('POST', '/api/login', server: ['CONTENT_TYPE' => 'application/json'], content: json_encode(['email' => $emails[2], 'password' => 'correct horse battery staple'], JSON_THROW_ON_ERROR));
            $client->request('GET', '/api/me');
            $other = json_decode((string) $client->getResponse()->getContent(), true, flags: JSON_THROW_ON_ERROR);
            $otherHeaders = ['CONTENT_TYPE' => 'application/json', 'HTTP_X_CSRF_TOKEN' => $other['videoCsrfToken']];
            $client->request('POST', $videoUrl, server: $otherHeaders, content: $reason);
            self::assertResponseStatusCodeSame(201);
            $client->request('POST', $commentUrl, server: $otherHeaders, content: $reason);
            self::assertResponseStatusCodeSame(201);
            $reportFactory = static::getContainer()->get('limiter.content_report_account');
            self::assertInstanceOf(RateLimiterFactoryInterface::class, $reportFactory);
            $reportLimiter = $reportFactory->create((string) $owners[2]);
            try {
                $reportLimiter->reset();
                $reportLimiter->consume(10);
                $client->request('POST', '/api/catalog/videos/'.$secondId.'/reports', server: $otherHeaders, content: $reason);
                self::assertResponseStatusCodeSame(429);
                self::assertTrue($client->getResponse()->headers->has('Retry-After'));
            } finally {
                $reportLimiter->reset();
            }
            $client->restart();
            $client->request('POST', '/api/login', server: ['CONTENT_TYPE' => 'application/json'], content: json_encode(['email' => $emails[0], 'password' => 'correct horse battery staple'], JSON_THROW_ON_ERROR));
            $client->request('GET', '/api/me');
            $owner = json_decode((string) $client->getResponse()->getContent(), true, flags: JSON_THROW_ON_ERROR);
            $ownerHeaders = ['CONTENT_TYPE' => 'application/json', 'HTTP_X_CSRF_TOKEN' => $owner['videoCsrfToken']];
            $client->request('POST', $videoUrl, server: $ownerHeaders, content: $reason);
            self::assertResponseStatusCodeSame(422);
            $db->executeStatement('DELETE FROM video_comment WHERE id = ?', [$comments[0]]);
            self::assertSame('First comment', $db->fetchOne('SELECT comment_snapshot FROM comment_report WHERE reporter_id = ? AND comment_id IS NULL', [$owners[1]]));
            $db->executeStatement('UPDATE video SET is_public = false WHERE id = ?', [$id]);
            $client->request('POST', $videoUrl, server: $ownerHeaders, content: $reason);
            self::assertResponseStatusCodeSame(404);
        } finally {
            foreach ($owners as $owner) {
                $db->executeStatement('DELETE FROM video WHERE owner_id = ?', [$owner]);
                $db->executeStatement('DELETE FROM app_user WHERE id = ?', [$owner]);
            }
        }
    }
}
