<?php

declare(strict_types=1);

namespace App\Controller;

use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\Routing\Attribute\Route;

final class DemoController
{
    #[Route('/api/demo', name: 'api_demo', methods: ['GET'])]
    public function __invoke(#[Autowire('%env(bool:DEMO_MODE)%')] bool $demoMode): JsonResponse
    {
        return new JsonResponse([
            'videoUploadsEnabled' => !$demoMode,
            'profileImageUploadsEnabled' => !$demoMode,
            'passwordResetEnabled' => !$demoMode,
        ], headers: ['Cache-Control' => 'no-store']);
    }
}
