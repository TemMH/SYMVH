<?php

declare(strict_types=1);

namespace App\Service;

use App\Repository\OutboxRepository;
use Doctrine\DBAL\Connection;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Messenger\Bridge\Amqp\Transport\AmqpStamp;
use Symfony\Component\Messenger\Exception\MessageDecodingFailedException;
use Symfony\Component\Messenger\Stamp\DelayStamp;
use Symfony\Component\Messenger\Stamp\MessageDecodingFailedStamp;
use Symfony\Component\Messenger\Stamp\SentStamp;
use Symfony\Component\Messenger\Stamp\TransportMessageIdStamp;
use Symfony\Component\Messenger\Transport\Sender\SenderInterface;
use Symfony\Component\Messenger\Transport\Serialization\SerializerInterface;

final class OutboxRelay
{
    public function __construct(
        private readonly Connection $db,
        private readonly OutboxRepository $outbox,
        #[Autowire(service: 'messenger.transport.native_php_serializer')] private readonly SerializerInterface $serializer,
        #[Autowire(service: 'messenger.transport.broker_video')] private readonly SenderInterface $video,
        #[Autowire(service: 'messenger.transport.broker_notifications')] private readonly SenderInterface $notifications,
    ) {}

    public function runOne(): bool
    {
        return $this->db->transactional(function (): bool {
            $job = $this->outbox->lockNext();
            if ($job === false) return false;
            try {
                $envelope = $this->serializer->decode(['body' => $job['body'], 'headers' => json_decode($job['headers'], true, flags: JSON_THROW_ON_ERROR)]);
            } catch (MessageDecodingFailedException|\JsonException) {
                $this->outbox->quarantine((int) $job['id']);
                return true;
            }
            if ($envelope->getMessage() instanceof MessageDecodingFailedException || $envelope->last(MessageDecodingFailedStamp::class) !== null) {
                $this->outbox->quarantine((int) $job['id']);
                return true;
            }
            // available_at already implements the original delay in the outbox.
            $envelope = $envelope->withoutAll(DelayStamp::class)->withoutAll(SentStamp::class)->withoutAll(TransportMessageIdStamp::class)
                ->with(new AmqpStamp(null, AMQP_MANDATORY, ['delivery_mode' => 2, 'message_id' => 'outbox-'.$job['id']]));
            $sender = $job['queue_name'] === 'default' ? $this->video : $this->notifications;
            $sender->send($envelope);
            // The AMQP sender waits for publisher confirmation before returning.
            $this->outbox->remove((int) $job['id']);
            return true;
        });
    }
}
