<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;

final class RegistrationService
{
    public function __construct(private readonly EntityManagerInterface $em, private readonly VerificationEmailSender $sender) {}

    public function register(string $email, string $password): User
    {
        $user = new User($email, password_hash($password, PASSWORD_DEFAULT));
        $token = bin2hex(random_bytes(32));
        $user->issueVerification($token, new \DateTimeImmutable('+24 hours', new \DateTimeZone('UTC')));
        $this->em->wrapInTransaction(function (EntityManagerInterface $em) use ($user, $token): void {
            $em->persist($user);
            $em->flush();
            $this->sender->send($user, $token);
        });
        return $user;
    }
}
