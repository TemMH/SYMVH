<?php

namespace App\Controller;

use App\Service\VideoService;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

final class VideoController extends AbstractController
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

    #[Route('/videos/{id}', methods: ['GET'])]
    public function show(int $id): Response
    {
        $video = $this->videoService->find($id);


        if (null === $video) {
            return new Response('Not Found', Response::HTTP_NOT_FOUND);
        }
        return new Response(
            $video->getTitle(),
        );
    }
}
