<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\Message\InspectVideo;
use App\Message\SendModerationEmail;
use App\Repository\OutboxRepository;
use App\Service\OutboxRelay;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\Transport\InMemory\InMemoryTransport;
use Symfony\Component\Messenger\Transport\Sender\SenderInterface;
use Symfony\Component\Messenger\Transport\Serialization\PhpSerializer;

final class OutboxRelayTest extends KernelTestCase
{
    public function testConcurrentRelaySkipsLocksAndFutureMessagesAndQuarantinesCorruptPayload(): void
    {
        self::bootKernel();
        $db = static::getContainer()->get(Connection::class);
        $second = DriverManager::getConnection($db->getParams());
        $serializer = new PhpSerializer();
        $sender = new InMemoryTransport($serializer);
        $relay = new OutboxRelay($db, new OutboxRepository($db), $serializer, $sender, $sender);
        $ids = [];
        try {
            foreach ([101, 102, 103, 104] as $value) {
                $encoded = $serializer->encode(new Envelope(new InspectVideo($value)));
                $ids[] = (int) $db->fetchOne("INSERT INTO messenger_messages (body, headers, queue_name, created_at, available_at) VALUES (?, ?, 'default', CURRENT_TIMESTAMP, CURRENT_TIMESTAMP - INTERVAL '1 second') RETURNING id", [$encoded['body'], json_encode($encoded['headers'], JSON_THROW_ON_ERROR)]);
            }
            $db->executeStatement("UPDATE messenger_messages SET available_at = CURRENT_TIMESTAMP + INTERVAL '1 hour' WHERE id = ?", [$ids[1]]);
            $db->executeStatement("UPDATE messenger_messages SET body = 'broken envelope' WHERE id = ?", [$ids[2]]);
            $second->beginTransaction();
            $second->fetchOne('SELECT id FROM messenger_messages WHERE id = ? FOR UPDATE', [$ids[0]]);
            self::assertTrue($relay->runOne());
            self::assertSame('failed', $db->fetchOne('SELECT queue_name FROM messenger_messages WHERE id = ?', [$ids[2]]));
            self::assertTrue($relay->runOne());
            self::assertSame(104, $sender->getSent()[0]->getMessage()->videoId);
            self::assertFalse($relay->runOne());
            $second->rollBack();
            self::assertTrue($relay->runOne());
            self::assertSame(101, $sender->getSent()[1]->getMessage()->videoId);
            self::assertFalse($relay->runOne());
        } finally {
            if ($second->isTransactionActive()) $second->rollBack();
            $second->close();
            foreach ($ids as $id) $db->delete('messenger_messages', ['id' => $id]);
        }
    }

    public function testUncertainConfirmationReplaysWithTheSameMessageId(): void
    {
        self::bootKernel();
        $db = static::getContainer()->get(Connection::class);
        $serializer = new PhpSerializer();
        $received = new InMemoryTransport($serializer);
        $sender = new class($received) implements SenderInterface {
            public bool $fail = true;
            public array $messageIds = [];
            public function __construct(private readonly InMemoryTransport $received) {}
            public function send(Envelope $envelope): Envelope
            {
                $this->messageIds[] = $envelope->last(\Symfony\Component\Messenger\Bridge\Amqp\Transport\AmqpStamp::class)->getAttributes()['message_id'];
                $this->received->send($envelope);
                if ($this->fail) { $this->fail = false; throw new \RuntimeException('Connection lost after acceptance'); }
                return $envelope;
            }
        };
        $relay = new OutboxRelay($db, new OutboxRepository($db), $serializer, $sender, $sender);
        $encoded = $serializer->encode(new Envelope(new InspectVideo(42)));
        $id = (int) $db->fetchOne("INSERT INTO messenger_messages (body, headers, queue_name, created_at, available_at) VALUES (?, ?, 'default', CURRENT_TIMESTAMP, CURRENT_TIMESTAMP - INTERVAL '1 second') RETURNING id", [$encoded['body'], json_encode($encoded['headers'], JSON_THROW_ON_ERROR)]);
        try {
            try { $relay->runOne(); self::fail('Expected lost confirmation'); }
            catch (\RuntimeException) { self::assertNotFalse($db->fetchOne('SELECT 1 FROM messenger_messages WHERE id = ?', [$id])); }
            self::assertTrue($relay->runOne());
            self::assertCount(2, $received->getSent());
            self::assertSame(['outbox-'.$id, 'outbox-'.$id], $sender->messageIds);
        } finally { $db->delete('messenger_messages', ['id' => $id]); }
    }

    public function testCommittedMessagesAreRelayedToTheirQueueAndFailuresRemainRetryable(): void
    {
        self::bootKernel();
        $db = static::getContainer()->get(Connection::class);
        $serializer = new PhpSerializer();
        $video = new InMemoryTransport($serializer);
        $notifications = new InMemoryTransport($serializer);
        $repository = new OutboxRepository($db);
        $relay = new OutboxRelay($db, $repository, $serializer, $video, $notifications);
        $ids = [];
        try {
            foreach ([['default', new InspectVideo(123)], ['notifications', new SendModerationEmail(456)]] as [$queue, $message]) {
                $encoded = $serializer->encode(new Envelope($message));
                $ids[] = (int) $db->fetchOne("INSERT INTO messenger_messages (body, headers, queue_name, created_at, available_at) VALUES (?, ?, ?, CURRENT_TIMESTAMP, CURRENT_TIMESTAMP - INTERVAL '1 second') RETURNING id", [$encoded['body'], json_encode($encoded['headers'], JSON_THROW_ON_ERROR), $queue]);
            }
            $failedSender = $this->createStub(SenderInterface::class);
            $failedSender->method('send')->willThrowException(new \RuntimeException('RabbitMQ unavailable'));
            try {
                (new OutboxRelay($db, $repository, $serializer, $failedSender, $notifications))->runOne();
                self::fail('The failed publication must be retryable');
            } catch (\RuntimeException $error) {
                self::assertSame('RabbitMQ unavailable', $error->getMessage());
                self::assertSame(2, (int) $db->fetchOne('SELECT COUNT(*) FROM messenger_messages WHERE id IN (?, ?)', $ids));
            }
            self::assertTrue($relay->runOne());
            self::assertTrue($relay->runOne());
            self::assertFalse($relay->runOne());
            self::assertCount(1, $video->getSent());
            self::assertCount(1, $notifications->getSent());
            self::assertSame(123, $video->getSent()[0]->getMessage()->videoId);
            self::assertSame(456, $notifications->getSent()[0]->getMessage()->notificationId);
            self::assertSame(0, (int) $db->fetchOne('SELECT COUNT(*) FROM messenger_messages WHERE id IN (?, ?)', $ids));
            // A transaction rollback must discard its outbox record too.
            $db->beginTransaction();
            $encoded = $serializer->encode(new Envelope(new InspectVideo(999)));
            $rolledBack = (int) $db->fetchOne("INSERT INTO messenger_messages (body, headers, queue_name, created_at, available_at) VALUES (?, ?, ?, CURRENT_TIMESTAMP, CURRENT_TIMESTAMP - INTERVAL '1 second') RETURNING id", [$encoded['body'], json_encode($encoded['headers'], JSON_THROW_ON_ERROR), 'default']);
            $db->rollBack();
            self::assertFalse($db->fetchOne('SELECT 1 FROM messenger_messages WHERE id = ?', [$rolledBack]));
        } finally {
            if ($db->isTransactionActive()) $db->rollBack();
            foreach ($ids as $id) $db->delete('messenger_messages', ['id' => $id]);
        }
    }
}
