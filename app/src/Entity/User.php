<?php

declare(strict_types=1);

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Table(name: 'app_user')]
class User
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(options: ['default' => false])]
    private bool $isVerified = false;

    #[ORM\Column(length: 64, nullable: true, unique: true)]
    private ?string $verificationTokenHash = null;

    #[ORM\Column(type: 'datetime_immutable', nullable: true)]
    private ?\DateTimeImmutable $verificationExpiresAt = null;

    public function __construct(
        #[ORM\Column(length: 254, unique: true)]
        private string $email,
        #[ORM\Column(length: 255)]
        private string $password,
    ) {}

    public function getId(): ?int { return $this->id; }
    public function getEmail(): string { return $this->email; }

    public function issueVerification(string $token, \DateTimeImmutable $expiresAt): void
    {
        $this->verificationTokenHash = hash('sha256', $token);
        $this->verificationExpiresAt = $expiresAt;
    }
}
