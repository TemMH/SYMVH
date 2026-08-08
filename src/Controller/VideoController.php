<?php

namespace App\Controller;

use App\Service\VideoService;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

final class VideoController
{
    public function __construct(
        private VideoService $videoService,
    ) {}



    #[Route('/videos/test')]
    public function test(): Response
    {
        return new Response(
            $this->videoService->getMessage()
        );
    }
}
