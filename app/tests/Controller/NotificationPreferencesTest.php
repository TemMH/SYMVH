<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\Message\SendModerationEmail;
use App\MessageHandler\SendModerationEmailHandler;
use App\Repository\NotificationPreferenceRepository;
use App\Repository\NotificationRepository;
use App\Service\ModerationService;
use Doctrine\DBAL\Connection;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Messenger\Transport\InMemory\InMemoryTransport;

final class NotificationPreferencesTest extends KernelTestCase
{
    public function testAllChannelCombinationsAndUnsentEmailOptOut(): void
    {
        self::bootKernel();
        $container = static::getContainer();
        $db = $container->get(Connection::class);
        $preferences = $container->get(NotificationPreferenceRepository::class);
        $notifications = $container->get(NotificationRepository::class);
        $service = $container->get(ModerationService::class);
        $transport = $container->get('messenger.transport.notifications');
        self::assertInstanceOf(InMemoryTransport::class, $transport);
        $ids = [];
        try {
            for ($i = 0; $i < 2; ++$i) $ids[] = (int) $db->fetchOne('INSERT INTO app_user (email, password) VALUES (?, ?) RETURNING id', [bin2hex(random_bytes(12)).'@example.org', 'unused test password']);
            foreach ([[false, false], [true, false], [false, true], [true, true]] as [$emailEnabled, $inAppEnabled]) {
                $preferences->save($ids[0], $emailEnabled, $inAppEnabled);
                $transport->reset();
                $db->delete('user_notification', ['user_id' => $ids[0]]);
                $video = (int) $db->fetchOne("INSERT INTO video (owner_id, title, stored_filename, status, is_public) VALUES (?, 'Test', ?, 'ready', true) RETURNING id", [$ids[0], bin2hex(random_bytes(16)).'.bin']);
                $report = (int) $db->fetchOne("INSERT INTO video_report (reporter_id, video_id, author_id, title_snapshot, reason, created_at) VALUES (?, ?, ?, 'Test', 'Reason', CURRENT_TIMESTAMP) RETURNING id", [$ids[1], $video, $ids[0]]);
                self::assertTrue($service->review('video', $report, 'hide', $ids[1], null));
                self::assertNotNull($db->fetchOne('SELECT moderated_at FROM video WHERE id = ?', [$video]));
                self::assertSame($inAppEnabled ? 1 : 0, $notifications->unreadCount($ids[0]));
                self::assertCount($inAppEnabled ? 1 : 0, $notifications->page($ids[0], null));
                self::assertCount($emailEnabled ? 1 : 0, $transport->getSent());
                if (!$inAppEnabled && $emailEnabled) {
                    $message = $transport->getSent()[0]->getMessage();
                    self::assertInstanceOf(SendModerationEmail::class, $message);
                    self::assertFalse($notifications->markRead($ids[0], $message->notificationId));
                    $preferences->save($ids[0], false, false);
                    $mailer = $this->createMock(MailerInterface::class);
                    $mailer->expects(self::never())->method('send');
                    (new SendModerationEmailHandler($db, $mailer, $preferences))($message);
                    self::assertNull($db->fetchOne('SELECT email_sent_at FROM user_notification WHERE id = ?', [$message->notificationId]));
                }
            }
        } finally {
            foreach ($ids as $id) {
                $db->executeStatement('DELETE FROM video WHERE owner_id = ?', [$id]);
                $db->delete('app_user', ['id' => $id]);
            }
        }
    }
}
