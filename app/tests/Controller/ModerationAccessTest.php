<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use Doctrine\DBAL\Connection;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

final class ModerationAccessTest extends WebTestCase
{
    public function testModeratorCanReviewAndRestoreContent(): void
    {
        $client = static::createClient();
        $db = static::getContainer()->get(Connection::class);
        $emails = [];
        $ids = [];
        try {
            for ($i = 0; $i < 3; ++$i) {
                $emails[] = bin2hex(random_bytes(12)).'@example.org';
                $db->insert('app_user', ['email' => $emails[$i], 'password' => password_hash('correct horse battery staple', PASSWORD_DEFAULT), 'is_verified' => true, 'is_moderator' => $i === 0 ? 'true' : 'false']);
                $ids[] = (int) $db->fetchOne('SELECT id FROM app_user WHERE email = ?', [$emails[$i]]);
            }
            $filename = bin2hex(random_bytes(16)).'.bin';
            $db->insert('video', ['owner_id' => $ids[1], 'title' => 'Video', 'stored_filename' => $filename, 'status' => 'ready', 'is_public' => 'true']);
            $video = (int) $db->fetchOne('SELECT id FROM video WHERE stored_filename = ?', [$filename]);
            foreach ([$ids[0], $ids[2]] as $reporter) {
                $db->insert('video_report', ['reporter_id' => $reporter, 'video_id' => $video, 'author_id' => $ids[1], 'title_snapshot' => 'Video', 'category' => 'spam', 'reason' => 'Reason', 'created_at' => date('Y-m-d H:i:s')]);
            }
            $report = (int) $db->fetchOne('SELECT id FROM video_report WHERE video_id = ? ORDER BY id LIMIT 1', [$video]);
            $otherFilename = bin2hex(random_bytes(16)).'.bin';
            $db->insert('video', ['owner_id' => $ids[1], 'title' => 'Newer video', 'stored_filename' => $otherFilename, 'status' => 'ready', 'is_public' => 'true']);
            $otherVideo = (int) $db->fetchOne('SELECT id FROM video WHERE stored_filename = ?', [$otherFilename]);
            $db->insert('video_report', ['reporter_id' => $ids[2], 'video_id' => $otherVideo, 'author_id' => $ids[1], 'title_snapshot' => 'Newer video', 'reason' => 'New report', 'created_at' => '2100-01-01 00:00:00']);
            $client->request('POST', '/api/login', server: ['CONTENT_TYPE' => 'application/json'], content: json_encode(['email' => $emails[0], 'password' => 'correct horse battery staple'], JSON_THROW_ON_ERROR));
            self::assertResponseIsSuccessful();
            $client->request('GET', '/api/me');
            $me = json_decode((string) $client->getResponse()->getContent(), true, flags: JSON_THROW_ON_ERROR);
            $headers = ['CONTENT_TYPE' => 'application/json', 'HTTP_X_CSRF_TOKEN' => $me['moderationCsrfToken']];
            $client->request('GET', '/api/moderation/reports');
            self::assertResponseIsSuccessful();
            $groups = json_decode((string) $client->getResponse()->getContent(), true, flags: JSON_THROW_ON_ERROR);
            $group = array_values(array_filter($groups['items'], static fn (array $item): bool => $item['type'] === 'video' && (int) $item['target_id'] === $video));
            self::assertCount(1, $group);
            self::assertSame(2, $group[0]['report_count']);
            self::assertCount(2, $group[0]['reports']);
            self::assertSame('spam', $group[0]['reports'][0]['category']);
            self::assertArrayNotHasKey('timestamp_seconds', $group[0]['reports'][0]);
            $ownGroups = array_values(array_filter($groups['items'], static fn (array $item): bool => $item['type'] === 'video' && in_array((int) $item['target_id'], [$video, $otherVideo], true)));
            self::assertSame($otherVideo, (int) $ownGroups[0]['target_id']);
            $client->request('GET', '/api/moderation/reports?sort=count');
            self::assertResponseIsSuccessful();
            $sorted = json_decode((string) $client->getResponse()->getContent(), true, flags: JSON_THROW_ON_ERROR);
            $ownGroups = array_values(array_filter($sorted['items'], static fn (array $item): bool => $item['type'] === 'video' && in_array((int) $item['target_id'], [$video, $otherVideo], true)));
            self::assertSame($video, (int) $ownGroups[0]['target_id']);
            $client->request('GET', '/api/moderation/reports?sort=invalid');
            self::assertResponseStatusCodeSame(400);
            $client->request('POST', '/api/moderation/reports/video/'.$report, server: ['CONTENT_TYPE' => 'application/json'], content: '{"decision":"hide"}');
            self::assertResponseStatusCodeSame(403);
            $client->request('POST', '/api/moderation/reports/video/'.$report, server: $headers, content: json_encode(['decision' => 'hide', 'explanation' => str_repeat('x', 1001)], JSON_THROW_ON_ERROR));
            self::assertResponseStatusCodeSame(422);
            $bus = $this->createStub(\Symfony\Component\Messenger\MessageBusInterface::class);
            $bus->method('dispatch')->willThrowException(new \RuntimeException('Queue unavailable'));
            $service = new \App\Service\ModerationService(static::getContainer()->get(Connection::class), static::getContainer()->get(\App\Repository\ModerationRepository::class), static::getContainer()->get(\App\Repository\NotificationRepository::class), $bus, static::getContainer()->get(\App\Repository\NotificationPreferenceRepository::class));
            try {
                $service->review('video', $report, 'hide', $ids[0], null);
                self::fail('Queue failure must abort the decision.');
            } catch (\RuntimeException $exception) {
                self::assertSame('Queue unavailable', $exception->getMessage());
            }
            self::assertNull($db->fetchOne('SELECT moderated_at FROM video WHERE id = ?', [$video]));
            self::assertSame('pending', $db->fetchOne('SELECT status FROM video_report WHERE id = ?', [$report]));
            self::assertSame(0, (int) $db->fetchOne('SELECT COUNT(*) FROM user_notification WHERE user_id = ?', [$ids[1]]));
            $client->request('POST', '/api/moderation/reports/video/'.$report, server: $headers, content: '{"decision":"hide","explanation":"Violates our community guidelines"}');
            self::assertResponseIsSuccessful();
            self::assertSame(2, (int) $db->fetchOne("SELECT COUNT(*) FROM video_report WHERE video_id = ? AND status = 'hidden'", [$video]));
            self::assertSame(1, (int) $db->fetchOne('SELECT COUNT(*) FROM user_notification WHERE user_id = ?', [$ids[1]]));
            self::assertSame('Violates our community guidelines', $db->fetchOne('SELECT explanation FROM user_notification WHERE user_id = ?', [$ids[1]]));
            $transport = static::getContainer()->get('messenger.transport.notifications');
            self::assertInstanceOf(\Symfony\Component\Messenger\Transport\InMemory\InMemoryTransport::class, $transport);
            self::assertCount(1, $transport->getSent());
            $client->request('POST', '/api/moderation/reports/video/'.$report, server: $headers, content: '{"decision":"hide"}');
            self::assertResponseStatusCodeSame(409);
            self::assertSame(1, (int) $db->fetchOne('SELECT COUNT(*) FROM user_notification WHERE user_id = ?', [$ids[1]]));
            $client->request('GET', '/api/moderation/reports?status=hidden');
            $hidden = json_decode((string) $client->getResponse()->getContent(), true, flags: JSON_THROW_ON_ERROR);
            $matching = array_values(array_filter($hidden['items'], static fn (array $item): bool => $item['type'] === 'video' && (int) $item['id'] === $report));
            self::assertTrue($matching[0]['is_hidden']);
            $client->request('GET', '/api/catalog/videos/'.$video);
            self::assertResponseStatusCodeSame(404);
            $client->request('POST', '/api/moderation/content/video/'.$video.'/restore', server: $headers);
            self::assertResponseIsSuccessful();
            self::assertSame(2, (int) $db->fetchOne('SELECT COUNT(*) FROM user_notification WHERE user_id = ?', [$ids[1]]));
            $client->request('POST', '/api/moderation/content/video/'.$video.'/restore', server: $headers);
            self::assertResponseStatusCodeSame(404);
            self::assertSame(2, (int) $db->fetchOne('SELECT COUNT(*) FROM user_notification WHERE user_id = ?', [$ids[1]]));
            $client->request('GET', '/api/catalog/videos/'.$video);
            self::assertResponseIsSuccessful();

            $comment = (int) $db->fetchOne('INSERT INTO video_comment (video_id, author_id, body, created_at) VALUES (?, ?, ?, CURRENT_TIMESTAMP) RETURNING id', [$video, $ids[1], 'A comment']);
            $db->insert('comment_report', ['reporter_id' => $ids[2], 'comment_id' => $comment, 'video_id' => $video, 'author_id' => $ids[1], 'comment_snapshot' => 'A comment', 'reason' => 'Reason', 'created_at' => date('Y-m-d H:i:s')]);
            $commentReport = (int) $db->fetchOne('SELECT id FROM comment_report WHERE comment_id = ?', [$comment]);
            $client->request('POST', '/api/moderation/reports/comment/'.$commentReport, server: $headers, content: '{"decision":"hide"}');
            self::assertResponseIsSuccessful();
            $client->request('GET', '/api/catalog/videos/'.$video.'/comments');
            self::assertResponseIsSuccessful();
            $comments = json_decode((string) $client->getResponse()->getContent(), true, flags: JSON_THROW_ON_ERROR);
            self::assertCount(0, $comments['items']);
            $client->request('POST', '/api/moderation/content/comment/'.$comment.'/restore', server: $headers);
            self::assertResponseIsSuccessful();
            $client->request('GET', '/api/catalog/videos/'.$video.'/comments');
            $comments = json_decode((string) $client->getResponse()->getContent(), true, flags: JSON_THROW_ON_ERROR);
            self::assertCount(1, $comments['items']);
            $db->insert('comment_report', ['reporter_id' => $ids[0], 'comment_id' => $comment, 'video_id' => $video, 'author_id' => $ids[1], 'comment_snapshot' => 'A comment', 'reason' => 'Another reason', 'created_at' => date('Y-m-d H:i:s')]);
            $secondReport = (int) $db->fetchOne('SELECT id FROM comment_report WHERE comment_id = ? AND reporter_id = ?', [$comment, $ids[0]]);
            $client->request('POST', '/api/moderation/reports/comment/'.$secondReport, server: $headers, content: '{"decision":"dismiss"}');
            self::assertResponseIsSuccessful();
            self::assertSame('dismissed', $db->fetchOne('SELECT status FROM comment_report WHERE id = ?', [$secondReport]));
            self::assertNull($db->fetchOne('SELECT moderated_at FROM video_comment WHERE id = ?', [$comment]));
            $client->request('POST', '/api/moderation/reports/comment/'.$secondReport, server: $headers, content: '{"decision":"hide"}');
            self::assertResponseStatusCodeSame(409);
        } finally {
            foreach ($ids as $id) {
                $db->executeStatement('DELETE FROM video WHERE owner_id = ?', [$id]);
                $db->executeStatement('DELETE FROM app_user WHERE id = ?', [$id]);
            }
        }
    }

    public function testOnlyModeratorsCanListReports(): void
    {
        $client = static::createClient();
        $client->request('GET', '/api/moderation/reports');
        self::assertResponseStatusCodeSame(401);

        $db = static::getContainer()->get(Connection::class);
        $email = bin2hex(random_bytes(12)).'@example.org';
        $db->insert('app_user', ['email' => $email, 'password' => password_hash('correct horse battery staple', PASSWORD_DEFAULT), 'is_verified' => true]);

        try {
            $client->request('POST', '/api/login', server: ['CONTENT_TYPE' => 'application/json'], content: json_encode(['email' => $email, 'password' => 'correct horse battery staple'], JSON_THROW_ON_ERROR));
            self::assertResponseIsSuccessful();
            $client->request('GET', '/api/moderation/reports');
            self::assertResponseStatusCodeSame(403);
            $client->request('POST', '/api/moderation/reports/video/1', server: ['CONTENT_TYPE' => 'application/json'], content: '{"decision":"hide"}');
            self::assertResponseStatusCodeSame(403);
        } finally {
            $db->delete('app_user', ['email' => $email]);
        }
    }
}
