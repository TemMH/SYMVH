<?php

declare(strict_types=1);

namespace App\MessageHandler;

use App\Message\SendPublicationEmail;
use App\Repository\NotificationPreferenceRepository;
use Doctrine\DBAL\Connection;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;
use Symfony\Component\Mime\Email;

#[AsMessageHandler]
final class SendPublicationEmailHandler
{
    public function __construct(private readonly Connection $db, private readonly MailerInterface $mailer, private readonly NotificationPreferenceRepository $preferences, #[Autowire('%env(APP_BASE_URL)%')] private readonly string $baseUrl) {}

    public function __invoke(SendPublicationEmail $message): void
    {
        $this->db->transactional(function () use ($message): void {
            $notification = $this->db->fetchAssociative(<<<'SQL'
                SELECT n.*, u.email FROM user_notification n
                JOIN app_user u ON u.id = n.user_id
                JOIN video v ON v.id = n.content_id AND v.is_public = true AND v.status = 'ready' AND v.moderated_at IS NULL
                JOIN author_subscription s ON s.author_id = v.owner_id AND s.subscriber_id = n.user_id
                WHERE n.id = ? AND n.action = 'published' AND n.email_sent_at IS NULL FOR UPDATE OF n
                SQL, [$message->notificationId]);
            if ($notification === false || !$this->preferences->get((int) $notification['user_id'])['emailEnabled']) return;
            $this->mailer->send((new Email())->from('no-reply@example.com')->to($notification['email'])
                ->subject('New video from a creator you follow')
                ->text($notification['content_snapshot']."\n\nWatch on K-PAC: ".rtrim($this->baseUrl, '/').'/video/'.$notification['content_id']));
            $this->db->executeStatement("UPDATE user_notification SET email_sent_at = CURRENT_TIMESTAMP AT TIME ZONE 'UTC' WHERE id = ?", [$message->notificationId]);
        });
    }
}
