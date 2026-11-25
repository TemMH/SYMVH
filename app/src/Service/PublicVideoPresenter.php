<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\Video;

final class PublicVideoPresenter
{
    public function __construct(private readonly VideoStorage $storage) {}

    public function data(Video $video): array
    {
        $author = $video->getOwner();
        return [
            'id' => $video->getId(),
            'title' => $video->getTitle(),
            'description' => $video->getDescription(),
            'category' => $video->getCategory(),
            'durationSeconds' => $video->getDurationSeconds(),
            'showInShorts' => $video->showInShorts(),
            'viewCount' => $video->getViewCount(),
            'author' => ['id' => $author->getId(), 'displayName' => $author->getDisplayName()],
            'playUrl' => '/api/catalog/videos/'.$video->getId().'/play',
            'thumbnailUrl' => $this->storage->thumbnailPath($video->getStoredFilename()) === null ? null : '/api/catalog/videos/'.$video->getId().'/thumbnail',
        ];
    }
}
