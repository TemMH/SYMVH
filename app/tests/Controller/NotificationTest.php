<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\Message\SendModerationEmail;
use App\MessageHandler\SendModerationEmailHandler;
use Doctrine\DBAL\Connection;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Mailer\MailerInterface;

final class NotificationTest extends WebTestCase
{
    public function testNotificationsArePrivatePaginatedAndRequireCsrfToMarkRead(): void
    {
        $client = static::createClient();
        $client->request('GET', '/api/me/notifications');
        self::assertResponseStatusCodeSame(401);
        $db = static::getContainer()->get(Connection::class);
        $email = bin2hex(random_bytes(12)).'@example.org';
        $otherEmail = bin2hex(random_bytes(12)).'@example.org';
        $ids = [];
        try {
            foreach ([$email, $otherEmail] as $address) {
                $ids[] = (int) $db->fetchOne('INSERT INTO app_user (email, password, is_verified) VALUES (?, ?, true) RETURNING id', [$address, password_hash('correct horse battery staple', PASSWORD_DEFAULT)]);
            }
            $foreign = (int) $db->fetchOne("INSERT INTO user_notification (user_id, content_type, content_id, action, content_snapshot, created_at) VALUES (?, 'video', 1, 'hidden', 'Private title', CURRENT_TIMESTAMP) RETURNING id", [$ids[1]]);
            for ($i = 0; $i < 21; ++$i) $db->executeStatement("INSERT INTO user_notification (user_id, content_type, content_id, action, content_snapshot, created_at) VALUES (?, 'comment', 1, 'hidden', 'My comment', CURRENT_TIMESTAMP)", [$ids[0]]);
            $client->request('POST', '/api/login', server: ['CONTENT_TYPE' => 'application/json'], content: json_encode(['email' => $email, 'password' => 'correct horse battery staple'], JSON_THROW_ON_ERROR));
            $client->request('GET', '/api/me');
            $me = json_decode((string) $client->getResponse()->getContent(), true, flags: JSON_THROW_ON_ERROR);
            $client->request('GET', '/api/me/notifications');
            self::assertResponseIsSuccessful();
            $page = json_decode((string) $client->getResponse()->getContent(), true, flags: JSON_THROW_ON_ERROR);
            self::assertCount(20, $page['items']);
            self::assertSame(21, $page['unreadCount']);
            self::assertNotContains($foreign, array_column($page['items'], 'id'));
            $id = $page['items'][0]['id'];
            $client->request('POST', '/api/me/notifications/'.$id.'/read');
            self::assertResponseStatusCodeSame(403);
            $headers = ['HTTP_X_CSRF_TOKEN' => $me['notificationCsrfToken']];
            $client->request('GET', '/api/me/settings/notifications');
            self::assertResponseIsSuccessful();
            $settings = json_decode((string) $client->getResponse()->getContent(), true, flags: JSON_THROW_ON_ERROR);
            self::assertSame(['emailEnabled' => true, 'inAppEnabled' => true], $settings);
            $client->request('PATCH', '/api/me/settings/notifications', server: ['CONTENT_TYPE' => 'application/json'], content: '{"emailEnabled":false,"inAppEnabled":true}');
            self::assertResponseStatusCodeSame(403);
            $settingsHeaders = ['CONTENT_TYPE' => 'application/json', 'HTTP_X_CSRF_TOKEN' => $me['settingsCsrfToken']];
            $client->request('PATCH', '/api/me/settings/notifications', server: $settingsHeaders, content: '{"emailEnabled":"false","inAppEnabled":true}');
            self::assertResponseStatusCodeSame(422);
            $client->request('PATCH', '/api/me/settings/notifications', server: $settingsHeaders, content: '{"emailEnabled":false,"inAppEnabled":false}');
            self::assertResponseIsSuccessful();
            $client->request('GET', '/api/me/settings/notifications');
            $settings = json_decode((string) $client->getResponse()->getContent(), true, flags: JSON_THROW_ON_ERROR);
            self::assertSame(['emailEnabled' => false, 'inAppEnabled' => false], $settings);
            self::assertSame(['emailEnabled' => true, 'inAppEnabled' => true], (new \App\Repository\NotificationPreferenceRepository($db))->get($ids[1]));
            $client->request('GET', '/api/me/notifications');
            $history = json_decode((string) $client->getResponse()->getContent(), true, flags: JSON_THROW_ON_ERROR);
            self::assertSame(21, $history['unreadCount']);
            $client->request('PATCH', '/api/me/settings/notifications', server: $settingsHeaders, content: '{"emailEnabled":true,"inAppEnabled":true}');
            self::assertResponseIsSuccessful();
            $client->request('POST', '/api/me/notifications/'.$foreign.'/read', server: $headers);
            self::assertResponseStatusCodeSame(404);
            foreach ([1, 2] as $_) {
                $client->request('POST', '/api/me/notifications/'.$id.'/read', server: $headers);
                self::assertResponseIsSuccessful();
            }
            self::assertSame(20, (int) $db->fetchOne('SELECT COUNT(*) FROM user_notification WHERE user_id = ? AND read_at IS NULL', [$ids[0]]));
            $client->request('GET', '/api/me/notifications?before='.$page['nextBefore']);
            $next = json_decode((string) $client->getResponse()->getContent(), true, flags: JSON_THROW_ON_ERROR);
            self::assertCount(1, $next['items']);
            self::assertNull($next['nextBefore']);

            $failedMailer = $this->createStub(MailerInterface::class);
            $failedMailer->method('send')->willThrowException(new \Symfony\Component\Mailer\Exception\TransportException('SMTP unavailable'));
            try {
                (new SendModerationEmailHandler($db, $failedMailer, new \App\Repository\NotificationPreferenceRepository($db)))(new SendModerationEmail($id));
                self::fail('SMTP errors must remain retryable.');
            } catch (\Symfony\Component\Mailer\Exception\TransportException) {
                self::assertNull($db->fetchOne('SELECT email_sent_at FROM user_notification WHERE id = ?', [$id]));
            }
            $mailer = $this->createMock(MailerInterface::class);
            $mailer->expects(self::once())->method('send')->with(self::callback(static fn (\Symfony\Component\Mime\RawMessage $email): bool => $email instanceof \Symfony\Component\Mime\Email && $email->getSubject() === 'Your comment was hidden' && str_contains($email->getTextBody() ?? '', 'My comment')));
            $handler = new SendModerationEmailHandler($db, $mailer, new \App\Repository\NotificationPreferenceRepository($db));
            $handler(new SendModerationEmail($id));
            $handler(new SendModerationEmail($id));
            self::assertNotNull($db->fetchOne('SELECT email_sent_at FROM user_notification WHERE id = ?', [$id]));
        } finally {
            foreach ($ids as $userId) $db->delete('app_user', ['id' => $userId]);
        }
    }
}
