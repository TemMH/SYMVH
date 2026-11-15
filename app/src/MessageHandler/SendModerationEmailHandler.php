<?php

declare(strict_types=1);

namespace App\MessageHandler;

use App\Message\SendModerationEmail;
use App\Repository\NotificationPreferenceRepository;
use Doctrine\DBAL\Connection;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;
use Symfony\Component\Mime\Email;

#[AsMessageHandler]
final class SendModerationEmailHandler
{
    public function __construct(private readonly Connection $db, private readonly MailerInterface $mailer, private readonly NotificationPreferenceRepository $preferences) {}

    public function __invoke(SendModerationEmail $message): void
    {
        $this->db->transactional(function () use ($message): void {
            $notification = $this->db->fetchAssociative('SELECT n.*, u.email FROM user_notification n JOIN app_user u ON u.id = n.user_id WHERE n.id = ? FOR UPDATE OF n', [$message->notificationId]);
            if ($notification === false || $notification['email_sent_at'] !== null) return;
            if (!$this->preferences->get((int) $notification['user_id'])['emailEnabled']) return;
            $subject = 'Your '.$notification['content_type'].' was '.$notification['action'];
            $text = $subject." by a K-PAC moderator.\n\n".$notification['content_snapshot'];
            if ($notification['explanation'] !== null) $text .= "\n\nModerator's explanation:\n".$notification['explanation'];
            $this->mailer->send((new Email())->from('no-reply@example.com')->to($notification['email'])->subject($subject)->text($text));
            $this->db->executeStatement("UPDATE user_notification SET email_sent_at = CURRENT_TIMESTAMP AT TIME ZONE 'UTC' WHERE id = ?", [$message->notificationId]);
        });
    }
}
