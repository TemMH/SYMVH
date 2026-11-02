<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\User;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\Email;

final class VerificationEmailSender
{
    public function __construct(
        private readonly MailerInterface $mailer,
        #[Autowire('%env(APP_BASE_URL)%')]
        private readonly string $baseUrl,
    ) {}

    public function send(User $user, string $token): void
    {
        $url = rtrim($this->baseUrl, '/').'/api/verify-email?token='.rawurlencode($token);
        $email = (new Email())
            ->from('no-reply@example.com')
            ->to($user->getEmail())
            ->subject('Confirm your email')
            ->text("Confirm your email using this link (valid for 24 hours):\n\n".$url);
        $this->mailer->send($email);
    }
}
