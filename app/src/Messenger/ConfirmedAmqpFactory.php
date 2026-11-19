<?php

declare(strict_types=1);

namespace App\Messenger;

use Symfony\Component\Messenger\Bridge\Amqp\Transport\AmqpFactory;
use Symfony\Component\Messenger\Exception\TransportException;

final class ConfirmedAmqpFactory extends AmqpFactory
{
    public function createChannel(\AMQPConnection $connection): \AMQPChannel
    {
        $channel = parent::createChannel($connection);
        // A publisher confirm alone also acknowledges an unroutable publication.
        $channel->setReturnCallback(static fn (): never => throw new TransportException('RabbitMQ returned an unroutable message'));
        return $channel;
    }
}
