<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\User;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/** @extends ServiceEntityRepository<User> */
final class UserRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, User::class);
    }

    public function findUnverifiedByEmail(string $email): ?User
    {
        return $this->findOneBy(['email' => $email, 'isVerified' => false]);
    }

    public function findVerifiedByEmail(string $email): ?User
    {
        return $this->findOneBy(['email' => $email, 'isVerified' => true]);
    }

    public function verifyEmail(string $tokenHash, \DateTimeImmutable $now): bool
    {
        return $this->getEntityManager()->getConnection()->executeStatement(
            'UPDATE app_user SET is_verified = TRUE, verification_token_hash = NULL, verification_expires_at = NULL WHERE verification_token_hash = ? AND verification_expires_at > ? AND is_verified = FALSE',
            [$tokenHash, $now->format('Y-m-d H:i:s')],
        ) === 1;
    }

    public function issuePasswordReset(int $id, string $tokenHash, \DateTimeImmutable $expiresAt): void
    {
        $this->getEntityManager()->getConnection()->executeStatement(
            'UPDATE app_user SET password_reset_token_hash = ?, password_reset_expires_at = ? WHERE id = ?',
            [$tokenHash, $expiresAt->format('Y-m-d H:i:s'), $id],
        );
    }

    public function resetPassword(string $tokenHash, string $passwordHash, \DateTimeImmutable $now): bool
    {
        return $this->getEntityManager()->getConnection()->executeStatement(
            'UPDATE app_user SET password = ?, password_reset_token_hash = NULL, password_reset_expires_at = NULL WHERE password_reset_token_hash = ? AND password_reset_expires_at > ?',
            [$passwordHash, $tokenHash, $now->format('Y-m-d H:i:s')],
        ) === 1;
    }
}
