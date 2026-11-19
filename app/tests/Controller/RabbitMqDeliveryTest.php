<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\Message\InspectVideo;
use App\Messenger\ConfirmedAmqpTransportFactory;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Messenger\Bridge\Amqp\Transport\AmqpStamp;
use Symfony\Component\Messenger\Bridge\Amqp\Transport\AmqpTransport;
use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\Exception\TransportException;
use Symfony\Component\Messenger\Transport\Serialization\PhpSerializer;

final class RabbitMqDeliveryTest extends KernelTestCase
{
    public function testProductionRefusesUnencryptedRabbitMqConnections(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        (new ConfirmedAmqpTransportFactory('prod'))->createTransport('amqp://localhost', [], new PhpSerializer());
    }

    public function testConfirmedMessagesAreDurableAndUnacknowledgedDeliveriesReturnAfterDisconnect(): void
    {
        self::bootKernel();
        $name = 'delivery_test_'.bin2hex(random_bytes(8));
        $dsn = $_ENV['RABBITMQ_TEST_DSN'];
        $options = ['connect_timeout' => 3, 'confirm_timeout' => 3, 'heartbeat' => 0,
            'exchange' => ['name' => $name, 'type' => 'fanout'], 'queues' => [$name => ['arguments' => ['x-queue-type' => 'quorum', 'x-delivery-limit' => -1]]]];
        $factory = new ConfirmedAmqpTransportFactory();
        $transport = $factory->createTransport($dsn, $options, new PhpSerializer());
        self::assertInstanceOf(AmqpTransport::class, $transport);
        $transport->send(new Envelope(new InspectVideo(42), [new AmqpStamp(null, AMQP_MANDATORY, ['message_id' => $name, 'delivery_mode' => 2])]));
        $first = $this->receive($transport);
        self::assertSame(42, $first->getMessage()->videoId);
        $stamp = $first->last(\Symfony\Component\Messenger\Bridge\Amqp\Transport\AmqpReceivedStamp::class);
        self::assertSame(2, $stamp->getAmqpEnvelope()->getDeliveryMode());
        self::assertSame($name, $stamp->getAmqpEnvelope()->getMessageId());
        // Closing a consumer before ack must return the delivery to the queue.
        $transport->close();
        $restarted = $factory->createTransport($dsn, $options, new PhpSerializer());
        self::assertInstanceOf(AmqpTransport::class, $restarted);
        $again = $this->receive($restarted);
        self::assertSame(42, $again->getMessage()->videoId);
        $restarted->ack($again);
        $restarted->close();

        $connection = \Symfony\Component\Messenger\Bridge\Amqp\Transport\Connection::fromDsn($dsn, $options);
        try {
            // Mandatory unroutable messages must fail even though the broker confirms them.
            $connection->queue($name)->unbind($name);
            $unroutable = $factory->createTransport($dsn, $options + ['auto_setup' => false], new PhpSerializer());
            try {
                $unroutable->send(new Envelope(new InspectVideo(43), [new AmqpStamp(null, AMQP_MANDATORY)]));
                self::fail('Unroutable messages must not be treated as delivered');
            } catch (TransportException $error) { self::assertStringContainsString('unroutable', $error->getMessage()); }
            finally { $unroutable->close(); }
        } finally {
            $connection->queue($name)->delete();
            $connection->exchange()->delete();
        }
    }

    private function receive(AmqpTransport $transport): Envelope
    {
        $deadline = microtime(true) + 5;
        do {
            foreach ($transport->get() as $envelope) return $envelope;
            usleep(50000);
        } while (microtime(true) < $deadline);
        self::fail('RabbitMQ did not deliver the test message within five seconds');
    }
}
