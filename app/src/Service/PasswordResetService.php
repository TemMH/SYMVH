<?php

declare(strict_types=1);

namespace App\Service;

use App\Repository\UserRepository;
use Doctrine\DBAL\Connection;
use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\Email;

final class PasswordResetService
{
    public function __construct(
        private readonly UserRepository $users,
        private readonly Connection $db,
        private readonly MailerInterface $mailer,
        private readonly LoggerInterface $logger,
        #[Autowire('%env(APP_BASE_URL)%')] private readonly string $baseUrl,
    ) {}

    public function request(string $address): void
    {
        $user = $this->users->findVerifiedByEmail($address);
        if ($user === null) {
            return;
        }
        $id = $user->getId();
        if ($id === null) {
            throw new \LogicException('User has no ID');
        }
        $token = bin2hex(random_bytes(32));
        try {
            $this->db->transactional(function () use ($id, $address, $token): void {
                $expires = new \DateTimeImmutable('+1 hour', new \DateTimeZone('UTC'));
                $this->users->issuePasswordReset($id, hash('sha256', $token), $expires);
                $url = rtrim($this->baseUrl, '/').'/reset-password?token='.$token;
                $this->mailer->send((new Email())
                    ->from('no-reply@example.com')
                    ->to($address)
                    ->subject('Reset your password')
                    ->text("Reset your password within one hour:\n\n".$url));
            });
        } catch (TransportExceptionInterface $error) {
            $this->logger->error('Could not send password reset email', ['exception' => $error]);
        }
    }

    public function confirm(string $token, string $password): bool
    {
        return $this->users->resetPassword(
            hash('sha256', $token),
            password_hash($password, PASSWORD_DEFAULT),
            new \DateTimeImmutable('now', new \DateTimeZone('UTC')),
        );
    }
}
