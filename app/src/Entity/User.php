<?php

declare(strict_types=1);

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Security\Core\User\PasswordAuthenticatedUserInterface;
use Symfony\Component\Security\Core\User\UserInterface;

#[ORM\Entity]
#[ORM\Table(name: 'app_user')]
class User implements UserInterface, PasswordAuthenticatedUserInterface
{
    #[ORM\Column(options: ['default' => false])]
    private bool $isModerator = false;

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

    #[ORM\Column(length: 64, nullable: true, unique: true)]
    private ?string $passwordResetTokenHash = null;

    #[ORM\Column(type: 'datetime_immutable', nullable: true)]
    private ?\DateTimeImmutable $passwordResetExpiresAt = null;

    #[ORM\Column(length: 80, nullable: true)]
    private ?string $displayName = null;

    #[ORM\Column(type: 'text', nullable: true)]
    private ?string $bio = null;

    #[ORM\Column(length: 40, nullable: true)]
    private ?string $avatarFilename = null;

    #[ORM\Column(length: 40, nullable: true)]
    private ?string $coverFilename = null;

    public function __construct(
        #[ORM\Column(length: 254, unique: true)]
        private string $email,
        #[ORM\Column(length: 255)]
        private string $password,
    ) {}

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getEmail(): string
    {
        return $this->email;
    }

    public function getUserIdentifier(): string
    {
        return $this->email;
    }

    public function getPassword(): string
    {
        return $this->password;
    }

    public function getRoles(): array
    {
        return $this->isModerator ? ['ROLE_USER', 'ROLE_MODERATOR'] : ['ROLE_USER'];
    }

    public function eraseCredentials(): void {}

    public function isVerified(): bool
    {
        return $this->isVerified;
    }

    public function getDisplayName(): ?string
    {
        return $this->displayName;
    }

    public function getBio(): ?string
    {
        return $this->bio;
    }

    public function getAvatarFilename(): ?string
    {
        return $this->avatarFilename;
    }

    public function setProfile(string $displayName, ?string $bio): void
    {
        $this->displayName = $displayName;
        $this->bio = $bio;
    }

    public function setAvatarFilename(string $filename): void
    {
        $this->avatarFilename = $filename;
    }

    public function getCoverFilename(): ?string
    {
        return $this->coverFilename;
    }

    public function setCoverFilename(string $filename): void
    {
        $this->coverFilename = $filename;
    }

    public function __serialize(): array
    {
        $data = (array) $this;
        $data["\0".self::class."\0password"] = hash('crc32c', $this->password);
        return $data;
    }

    public function issueVerification(string $token, \DateTimeImmutable $expiresAt): void
    {
        $this->verificationTokenHash = hash('sha256', $token);
        $this->verificationExpiresAt = $expiresAt;
    }
}
