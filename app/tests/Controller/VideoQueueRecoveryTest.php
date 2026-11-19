<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use Doctrine\DBAL\Connection;
use Symfony\Component\Messenger\Bridge\Doctrine\Transport\Connection as MessengerConnection;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

final class VideoQueueRecoveryTest extends KernelTestCase
{
    public function testAbandonedMessageCanBeRedeliveredWhileHeartbeatProtectsActiveMessage(): void
    {
        self::bootKernel();
        $db = static::getContainer()->get(Connection::class);
        $config = MessengerConnection::buildConfiguration($_ENV['MESSENGER_TRANSPORT_DSN']);
        $config['queue_name'] = 'recovery_test_'.bin2hex(random_bytes(8));
        $queue = new MessengerConnection($config, $db);
        $secondWorker = new MessengerConnection($config, $db);
        $id = $queue->send('isolated recovery test', []);

        try {
            $db->executeStatement("UPDATE messenger_messages SET available_at = CURRENT_TIMESTAMP AT TIME ZONE 'UTC' - INTERVAL '2 seconds' WHERE id = ?", [$id]);
            self::assertNotNull($queue->get());
            self::assertNull($secondWorker->get());

            $db->executeStatement("UPDATE messenger_messages SET delivered_at = CURRENT_TIMESTAMP AT TIME ZONE 'UTC' - INTERVAL '90 seconds' WHERE id = ?", [$id]);
            $queue->keepalive($id, 20);
            self::assertNull($secondWorker->get(), 'The heartbeat must keep an active job unavailable.');

            $db->executeStatement("UPDATE messenger_messages SET delivered_at = CURRENT_TIMESTAMP AT TIME ZONE 'UTC' - INTERVAL '130 seconds' WHERE id = ?", [$id]);
            $restartedWorker = new MessengerConnection($config, $db);
            $redelivered = $restartedWorker->get();
            self::assertNotNull($redelivered, 'An abandoned job must be available after two minutes.');
            self::assertSame($id, (string) $redelivered[0]['id']);
        } finally {
            $db->delete('messenger_messages', ['id' => $id, 'queue_name' => $config['queue_name']]);
        }
    }
}
