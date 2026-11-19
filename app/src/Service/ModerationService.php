<?php

declare(strict_types=1);

namespace App\Service;

use App\Message\SendModerationEmail;
use App\Repository\ModerationRepository;
use App\Repository\NotificationRepository;
use App\Repository\NotificationPreferenceRepository;
use Doctrine\DBAL\Connection;
use Symfony\Component\Messenger\MessageBusInterface;

final class ModerationService
{
    public function __construct(private readonly Connection $db, private readonly ModerationRepository $reports, private readonly NotificationRepository $notifications, private readonly MessageBusInterface $bus, private readonly NotificationPreferenceRepository $preferences) {}

    public function review(string $type, int $id, string $decision, int $moderatorId, ?string $explanation): bool
    {
        return $this->db->transactional(function () use ($type, $id, $decision, $moderatorId, $explanation): bool {
            $event = $this->reports->review($type, $id, $decision, $moderatorId);
            if ($event === false) return false;
            if ($event !== []) $this->notify($event, 'hidden', $moderatorId, $explanation);
            return true;
        });
    }

    public function restore(string $type, int $id, int $moderatorId): bool
    {
        return $this->db->transactional(function () use ($type, $id, $moderatorId): bool {
            $event = $this->reports->restore($type, $id);
            if ($event === false) return false;
            $this->notify($event, 'restored', $moderatorId, null);
            return true;
        });
    }

    private function notify(array $event, string $action, int $moderatorId, ?string $explanation): void
    {
        $preferences = $this->preferences->get((int) $event['user_id']);
        if (!$preferences['emailEnabled'] && !$preferences['inAppEnabled']) return;
        $id = $this->notifications->create($event, $action, $moderatorId, $explanation, $preferences['inAppEnabled']);
        if ($preferences['emailEnabled']) $this->bus->dispatch(new SendModerationEmail($id));
    }
}
