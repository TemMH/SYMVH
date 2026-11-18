<?php

declare(strict_types=1);

namespace App\MessageHandler;

use App\Message\NotifyVideoSubscribers;
use App\Message\SendPublicationEmail;
use App\Repository\PublicationNotificationRepository;
use Doctrine\DBAL\Connection;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;
use Symfony\Component\Messenger\MessageBusInterface;

#[AsMessageHandler]
final class NotifyVideoSubscribersHandler
{
    public function __construct(private readonly Connection $db, private readonly PublicationNotificationRepository $notifications, private readonly MessageBusInterface $bus) {}

    public function __invoke(NotifyVideoSubscribers $message): void
    {
        $this->db->transactional(function () use ($message): void {
            $publication = $this->notifications->publication($message->publicationId);
            if ($publication === false) return;
            $recipients = $this->notifications->recipients($publication, $message->afterUserId);
            foreach ($recipients as $recipient) {
                $id = $this->notifications->create($publication, $recipient);
                if ($id !== null && $recipient['email_enabled']) $this->bus->dispatch(new SendPublicationEmail($id));
            }
            if (count($recipients) === 100) {
                $this->bus->dispatch(new NotifyVideoSubscribers($message->publicationId, (int) $recipients[array_key_last($recipients)]['subscriber_id']));
            }
        });
    }
}
