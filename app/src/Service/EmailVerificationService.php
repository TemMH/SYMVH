<?php

declare(strict_types=1);

namespace App\Service;

use App\Repository\UserRepository;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;

final class EmailVerificationService
{
    public function __construct(
        private readonly UserRepository $users,
        private readonly EntityManagerInterface $em,
        private readonly VerificationEmailSender $sender,
        private readonly LoggerInterface $logger,
    ) {}

    public function resend(string $email): void
    {
        $user = $this->users->findUnverifiedByEmail($email);
        if ($user === null) {
            return;
        }
        $token = bin2hex(random_bytes(32));
        try {
            $this->em->wrapInTransaction(function (EntityManagerInterface $em) use ($user, $token): void {
                $user->issueVerification($token, new \DateTimeImmutable('+24 hours', new \DateTimeZone('UTC')));
                $em->flush();
                $this->sender->send($user, $token);
            });
        } catch (TransportExceptionInterface $error) {
            $this->logger->error('Could not send verification email', ['exception' => $error]);
        }
    }

    public function verify(string $token): bool
    {
        return $this->users->verifyEmail(hash('sha256', $token), new \DateTimeImmutable('now', new \DateTimeZone('UTC')));
    }
}
