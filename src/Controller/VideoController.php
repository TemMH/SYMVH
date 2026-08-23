<?php

namespace App\Controller;

use App\DTO\Video\CreateVideoDTO;
use App\Service\VideoService;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Validator\Validator\ValidatorInterface;

#[Route("api/videos", name: "video")]
final class VideoController extends AbstractController
{
    public function __construct(
        private VideoService $videoService,
        private ValidatorInterface $validator,
    )
    {
    }

    #[Route('/{id}', methods: ['GET'])]
    public function show(int $id): JsonResponse
    {
        $video = $this->videoService->getVideo($id);

        if (null === $video) {
            return new JsonResponse(['error' => 'Not Found'], Response::HTTP_NOT_FOUND);
        }
        return new JsonResponse([
            'id' => $video->id,
            'title' => $video->title,
        ]);
    }

    #[Route("", methods: ['POST'])]
    public function create(Request $request): JsonResponse
    {
        $data = $request->toArray();

        $dto = new CreateVideoDTO(
            title: $data['title'] ?? '',
        );

        $errors = $this->validator->validate($dto);


//        if (!isset($data["title"]) || !is_string($data["title"])) {
//            return new JsonResponse(
//                ['error' => 'title is empty'],
//                Response::HTTP_BAD_REQUEST
//            );
//        }

        if (count($errors) > 0) {
            return new JsonResponse([
                'errors' => (string) $errors,
            ], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        $video = $this->videoService->createVideo($dto);

        return new JsonResponse([
            'id' => $video->id,
            'title' => $video->title,
        ], Response::HTTP_CREATED);
    }
}
