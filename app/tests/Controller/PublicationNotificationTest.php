<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\Entity\Video;
use App\Message\NotifyVideoSubscribers;
use App\Message\SendPublicationEmail;
use App\MessageHandler\NotifyVideoSubscribersHandler;
use App\MessageHandler\SendPublicationEmailHandler;
use App\Repository\NotificationPreferenceRepository;
use App\Repository\NotificationRepository;
use App\Service\VideoPublicationService;
use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mailer\Exception\TransportException;
use Symfony\Component\Messenger\Transport\InMemory\InMemoryTransport;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Mime\Email;

final class PublicationNotificationTest extends KernelTestCase
{
    public function testPublicationNotifiesOnceAndRespectsChannelsSubscriptionsAndVisibility(): void
    {
        self::bootKernel();
        $container = static::getContainer();
        $db = $container->get(Connection::class);
        $preferences = $container->get(NotificationPreferenceRepository::class);
        $notifications = $container->get(NotificationRepository::class);
        $transport = $container->get('messenger.transport.notifications');
        self::assertInstanceOf(InMemoryTransport::class, $transport);
        $ids = [];
        $videoId = null;
        $path = null;
        try {
            for ($i = 0; $i < 7; ++$i) $ids[] = (int) $db->fetchOne('INSERT INTO app_user (email, password) VALUES (?, ?) RETURNING id', [bin2hex(random_bytes(12)).'@example.org', 'unused']);
            foreach (array_slice($ids, 1, 5) as $id) $db->insert('author_subscription', ['subscriber_id' => $id, 'author_id' => $ids[0]]);
            $preferences->save($ids[2], false, true);
            $preferences->save($ids[3], true, false);
            $preferences->save($ids[4], false, false);
            $filename = bin2hex(random_bytes(16)).'.bin';
            $videoId = (int) $db->fetchOne("INSERT INTO video (owner_id, title, stored_filename, status) VALUES (?, 'New story', ?, 'ready') RETURNING id", [$ids[0], $filename]);
            $path = $container->getParameter('kernel.project_dir').'/var/videos/'.$filename.'.mp4';
            if (!is_dir(dirname($path))) mkdir(dirname($path), 0770, true);
            file_put_contents($path, 'test video');
            $video = $container->get(EntityManagerInterface::class)->find(Video::class, $videoId);
            self::assertInstanceOf(Video::class, $video);
            $publication = $container->get(VideoPublicationService::class);
            self::assertTrue($publication->publish($video));
            self::assertTrue($publication->publish($video));
            $publication->withdraw($video);
            self::assertTrue($publication->publish($video));
            self::assertCount(1, $transport->getSent());
            $message = $transport->getSent()[0]->getMessage();
            self::assertInstanceOf(NotifyVideoSubscribers::class, $message);
            // A late subscriber and a former subscriber must not receive this event.
            $db->insert('author_subscription', ['subscriber_id' => $ids[6], 'author_id' => $ids[0]]);
            $db->delete('author_subscription', ['subscriber_id' => $ids[5], 'author_id' => $ids[0]]);
            $transport->reset();
            $handler = $container->get(NotifyVideoSubscribersHandler::class);
            $handler($message);
            $handler($message);
            self::assertSame(3, (int) $db->fetchOne('SELECT COUNT(*) FROM user_notification WHERE publication_id = ?', [$message->publicationId]));
            self::assertCount(2, $transport->getSent());
            foreach ([$ids[0], $ids[4], $ids[5], $ids[6]] as $id) self::assertCount(0, $notifications->page($id, null));
            self::assertCount(1, $notifications->page($ids[1], null));
            self::assertCount(1, $notifications->page($ids[2], null));
            self::assertCount(0, $notifications->page($ids[3], null));
            $emailMessage = $transport->getSent()[0]->getMessage();
            self::assertInstanceOf(SendPublicationEmail::class, $emailMessage);
            $failedMailer = $this->createStub(MailerInterface::class);
            $failedMailer->method('send')->willThrowException(new TransportException('SMTP unavailable'));
            try {
                (new SendPublicationEmailHandler($db, $failedMailer, $preferences, 'http://localhost:5173'))($emailMessage);
                self::fail('SMTP failure must remain retryable');
            } catch (TransportException) {
                self::assertNull($db->fetchOne('SELECT email_sent_at FROM user_notification WHERE id = ?', [$emailMessage->notificationId]));
            }
            $mailer = $this->createMock(MailerInterface::class);
            $mailer->expects(self::once())->method('send')->with(self::callback(static fn ($email): bool => $email instanceof Email && str_contains($email->getTextBody() ?? '', '/video/'.$videoId)));
            $emailHandler = new SendPublicationEmailHandler($db, $mailer, $preferences, 'http://localhost:5173');
            $emailHandler($emailMessage);
            $emailHandler($emailMessage);
            self::assertNotNull($db->fetchOne('SELECT email_sent_at FROM user_notification WHERE id = ?', [$emailMessage->notificationId]));
            $otherEmail = $transport->getSent()[1]->getMessage();
            self::assertInstanceOf(SendPublicationEmail::class, $otherEmail);
            $neverMailer = $this->createMock(MailerInterface::class);
            $neverMailer->expects(self::never())->method('send');
            $guarded = new SendPublicationEmailHandler($db, $neverMailer, $preferences, 'http://localhost:5173');
            $preferences->save($ids[3], false, false);
            $guarded($otherEmail);
            $preferences->save($ids[3], true, false);
            $db->executeStatement('UPDATE video SET moderated_at = CURRENT_TIMESTAMP WHERE id = ?', [$videoId]);
            $guarded($otherEmail);
            $db->executeStatement('UPDATE video SET moderated_at = NULL, is_public = false WHERE id = ?', [$videoId]);
            $guarded($otherEmail);
            $db->executeStatement('UPDATE video SET is_public = true WHERE id = ?', [$videoId]);
            $db->delete('author_subscription', ['subscriber_id' => $ids[3], 'author_id' => $ids[0]]);
            $guarded($otherEmail);
            // Queue failure must roll back publication as well as its event.
            $db->delete('video_publication', ['video_id' => $videoId]);
            $publication->withdraw($video);
            $failedBus = $this->createStub(MessageBusInterface::class);
            $failedBus->method('dispatch')->willThrowException(new \RuntimeException('Queue unavailable'));
            $failedPublication = new VideoPublicationService($container->get(EntityManagerInterface::class), $container->get(\App\Service\VideoStorage::class), $failedBus, $container->get(\App\Repository\VideoPublicationRepository::class));
            try {
                $failedPublication->publish($video);
                self::fail('Queue failure must roll back the publication');
            } catch (\RuntimeException $error) {
                self::assertSame('Queue unavailable', $error->getMessage());
                self::assertFalse($db->fetchOne('SELECT is_public FROM video WHERE id = ?', [$videoId]));
                self::assertSame(0, (int) $db->fetchOne('SELECT COUNT(*) FROM video_publication WHERE video_id = ?', [$videoId]));
            }
        } finally {
            if ($videoId !== null) $db->delete('video', ['id' => $videoId]);
            foreach ($ids as $id) $db->delete('app_user', ['id' => $id]);
            if ($path !== null) @unlink($path);
        }
    }

    public function testFanOutContinuesInBatchesWithoutDuplicateNotifications(): void
    {
        self::bootKernel();
        $container = static::getContainer();
        $db = $container->get(Connection::class);
        $ids = [];
        $video = null;
        try {
            for ($i = 0; $i < 106; ++$i) $ids[] = (int) $db->fetchOne('INSERT INTO app_user (email, password) VALUES (?, ?) RETURNING id', [bin2hex(random_bytes(12)).'@example.org', 'unused']);
            foreach (array_slice($ids, 1) as $id) {
                $db->insert('author_subscription', ['subscriber_id' => $id, 'author_id' => $ids[0]]);
                $container->get(NotificationPreferenceRepository::class)->save($id, false, true);
            }
            $video = (int) $db->fetchOne("INSERT INTO video (owner_id, title, stored_filename, status, is_public) VALUES (?, 'Batch', ?, 'ready', true) RETURNING id", [$ids[0], bin2hex(random_bytes(16)).'.bin']);
            $publication = (int) $db->fetchOne('INSERT INTO video_publication (video_id) VALUES (?) RETURNING id', [$video]);
            $handler = $container->get(NotifyVideoSubscribersHandler::class);
            $transport = $container->get('messenger.transport.notifications');
            self::assertInstanceOf(InMemoryTransport::class, $transport);
            $handler(new NotifyVideoSubscribers($publication));
            self::assertSame(100, (int) $db->fetchOne('SELECT COUNT(*) FROM user_notification WHERE publication_id = ?', [$publication]));
            self::assertCount(1, $transport->getSent());
            $next = $transport->getSent()[0]->getMessage();
            self::assertInstanceOf(NotifyVideoSubscribers::class, $next);
            $handler($next);
            $handler($next);
            self::assertSame(105, (int) $db->fetchOne('SELECT COUNT(*) FROM user_notification WHERE publication_id = ?', [$publication]));
        } finally {
            if ($video !== null) $db->delete('video', ['id' => $video]);
            foreach ($ids as $id) $db->delete('app_user', ['id' => $id]);
        }
    }
}
