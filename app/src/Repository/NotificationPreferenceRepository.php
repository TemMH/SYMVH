<?php

declare(strict_types=1);

namespace App\Repository;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\ParameterType;

final class NotificationPreferenceRepository
{
    public function __construct(private readonly Connection $db) {}

    public function get(int $userId): array
    {
        $row = $this->db->fetchAssociative('SELECT email_enabled, in_app_enabled FROM notification_preferences WHERE user_id = ?', [$userId]);
        return $row === false ? ['emailEnabled' => true, 'inAppEnabled' => true] : ['emailEnabled' => (bool) $row['email_enabled'], 'inAppEnabled' => (bool) $row['in_app_enabled']];
    }

    public function save(int $userId, bool $emailEnabled, bool $inAppEnabled): void
    {
        $this->db->executeStatement(<<<'SQL'
            INSERT INTO notification_preferences (user_id, email_enabled, in_app_enabled) VALUES (?, ?, ?)
            ON CONFLICT (user_id) DO UPDATE SET email_enabled = EXCLUDED.email_enabled, in_app_enabled = EXCLUDED.in_app_enabled
            SQL, [$userId, $emailEnabled, $inAppEnabled], [ParameterType::INTEGER, ParameterType::BOOLEAN, ParameterType::BOOLEAN]);
    }
}
