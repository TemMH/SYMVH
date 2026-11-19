<?php

declare(strict_types=1);

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
class Video
{
    #[ORM\Column(type: 'datetime_immutable', nullable: true)]
    private ?\DateTimeImmutable $moderatedAt = null;

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 16)]
    private string $status = 'queued';

    #[ORM\Column(nullable: true)]
    private ?int $durationSeconds = null;

    #[ORM\Column(options: ['default' => false])]
    private bool $isPublic = false;

    #[ORM\Column(options: ['default' => 0])]
    private int $viewCount = 0;

    public function __construct(
        #[ORM\ManyToOne(targetEntity: User::class)]
        #[ORM\JoinColumn(nullable: false)]
        private User $owner,
        #[ORM\Column(length: 120)]
        private string $title,
        #[ORM\Column(length: 36, unique: true)]
        private string $storedFilename,
        #[ORM\Column(type: 'text', nullable: true)]
        private ?string $description = null,
        #[ORM\Column(length: 32, nullable: true)]
        private ?string $category = null,
    ) {}

    public function getId(): ?int { return $this->id; }
    public function getOwner(): User { return $this->owner; }
    public function getTitle(): string { return $this->title; }
    public function getStatus(): string { return $this->status; }
    public function getStoredFilename(): string { return $this->storedFilename; }
    public function getDurationSeconds(): ?int { return $this->durationSeconds; }
    public function getDescription(): ?string { return $this->description; }
    public function getCategory(): ?string { return $this->category; }
    public function isPublic(): bool { return $this->isPublic; }
    public function getViewCount(): int { return $this->viewCount; }
    public function updateDetails(string $title, ?string $description, ?string $category): void
    {
        $this->title = $title;
        $this->description = $description;
        $this->category = $category;
    }
    public function publish(): void { $this->isPublic = true; }
    public function withdraw(): void { $this->isPublic = false; }
    public function markProcessing(): void { $this->status = 'processing'; }
    public function markReady(int $seconds): void { $this->status = 'ready'; $this->durationSeconds = $seconds; }
    public function markInvalid(): void { $this->status = 'invalid'; $this->durationSeconds = null; }
    public function markFailed(): void { $this->status = 'failed'; $this->durationSeconds = null; }
    public function markQueued(): void { $this->status = 'queued'; $this->durationSeconds = null; }
}
