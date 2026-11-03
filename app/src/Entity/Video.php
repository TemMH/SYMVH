<?php

declare(strict_types=1);

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
class Video
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 16)]
    private string $status = 'queued';

    #[ORM\Column(nullable: true)]
    private ?int $durationSeconds = null;

    public function __construct(
        #[ORM\ManyToOne(targetEntity: User::class)]
        #[ORM\JoinColumn(nullable: false)]
        private User $owner,
        #[ORM\Column(length: 120)]
        private string $title,
        #[ORM\Column(length: 36, unique: true)]
        private string $storedFilename,
    ) {}

    public function getId(): ?int { return $this->id; }
    public function getOwner(): User { return $this->owner; }
    public function getTitle(): string { return $this->title; }
    public function getStatus(): string { return $this->status; }
    public function getStoredFilename(): string { return $this->storedFilename; }
    public function getDurationSeconds(): ?int { return $this->durationSeconds; }
    public function markProcessing(): void { $this->status = 'processing'; }
    public function markReady(int $seconds): void { $this->status = 'ready'; $this->durationSeconds = $seconds; }
    public function markInvalid(): void { $this->status = 'invalid'; $this->durationSeconds = null; }
    public function markFailed(): void { $this->status = 'failed'; $this->durationSeconds = null; }
    public function markQueued(): void { $this->status = 'queued'; $this->durationSeconds = null; }
}
