<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpFoundation\File\UploadedFile;

final class ProfileService
{
    public function __construct(private readonly EntityManagerInterface $em, private readonly AvatarStorage $avatars) {}

    public function update(User $user, string $name, ?string $bio): void
    {
        $user->setProfile($name, $bio);
        $this->em->flush();
    }

    public function updateAvatar(User $user, UploadedFile $file): bool
    {
        $filename = $this->avatars->store($file);
        if ($filename === null) {
            return false;
        }
        $oldFilename = $user->getAvatarFilename();
        try {
            $user->setAvatarFilename($filename);
            $this->em->flush();
        } catch (\Throwable $error) {
            $this->avatars->remove($filename);
            throw $error;
        }
        $this->avatars->remove($oldFilename);
        return true;
    }

    public function updateCover(User $user, UploadedFile $file): bool
    {
        $filename = $this->avatars->store($file);
        if ($filename === null) {
            return false;
        }
        $oldFilename = $user->getCoverFilename();
        try {
            $user->setCoverFilename($filename);
            $this->em->flush();
        } catch (\Throwable $error) {
            $this->avatars->remove($filename);
            throw $error;
        }
        $this->avatars->remove($oldFilename);
        return true;
    }
}
