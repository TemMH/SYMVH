<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

final class RegistrationService
{
    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly VerificationEmailSender $sender,
        #[Autowire('%env(bool:DEMO_MODE)%')] private readonly bool $demoMode,
    ) {}

    public function requiresEmailVerification(): bool
    {
        return !$this->demoMode;
    }

    public function register(string $email, string $password): User
    {
        $user = new User($email, password_hash($password, PASSWORD_DEFAULT));
        $token = $this->requiresEmailVerification() ? bin2hex(random_bytes(32)) : null;
        $this->em->wrapInTransaction(function (EntityManagerInterface $em) use ($user, $token): void {
            if ($token !== null) {
                $user->issueVerification($token, new \DateTimeImmutable('+24 hours', new \DateTimeZone('UTC')));
            }
            $em->persist($user);
            $em->flush();
            if ($token !== null) {
                $this->sender->send($user, $token);
            }
        });
        return $user;
    }
}
