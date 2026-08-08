<?php

namespace App\Controller;

use App\Service\VideoService;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

final class VideoController
{
    public function __construct(
        private VideoService $videoService,
    ) {}



    #[Route('/videos', methods: ['GET'])]
    public function index(Request $request): Response
    {
//        return new Response(
//            $this->videoService->getMessage()
//        );

        return new Response(
            $request->getMethod() . ' ' . $request->getPathInfo(),
        );
    }
}
