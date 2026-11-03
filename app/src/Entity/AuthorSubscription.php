<?php

declare(strict_types=1);

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Table(name: 'author_subscription')]
final class AuthorSubscription
{
    public function __construct(
        #[ORM\Id]
        #[ORM\ManyToOne(targetEntity: User::class)]
        #[ORM\JoinColumn(name: 'subscriber_id', referencedColumnName: 'id', nullable: false, onDelete: 'CASCADE')]
        private User $subscriber,
        #[ORM\Id]
        #[ORM\ManyToOne(targetEntity: User::class)]
        #[ORM\JoinColumn(name: 'author_id', referencedColumnName: 'id', nullable: false, onDelete: 'CASCADE')]
        private User $author,
    ) {}

    public function getAuthor(): User
    {
        return $this->author;
    }
}
