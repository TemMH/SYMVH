<?php

declare(strict_types=1);

namespace App\Messenger;

use Symfony\Component\Messenger\Bridge\Amqp\Transport\AmqpTransport;
use Symfony\Component\Messenger\Bridge\Amqp\Transport\AmqpTransportFactory;
use Symfony\Component\Messenger\Bridge\Amqp\Transport\Connection;
use Symfony\Component\Messenger\Transport\Serialization\SerializerInterface;
use Symfony\Component\Messenger\Transport\TransportInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

final class ConfirmedAmqpTransportFactory extends AmqpTransportFactory
{
    public function __construct(#[Autowire('%kernel.environment%')] private readonly string $environment = 'dev') {}

    public function createTransport(#[\SensitiveParameter] string $dsn, #[\SensitiveParameter] array $options, SerializerInterface $serializer): TransportInterface
    {
        if ($this->environment === 'prod' && !str_starts_with($dsn, 'amqps://')) throw new \InvalidArgumentException('Production RabbitMQ requires an AMQPS endpoint');
        unset($options['transport_name']);
        return new AmqpTransport(Connection::fromDsn($dsn, $options, new ConfirmedAmqpFactory()), $serializer);
    }
}
