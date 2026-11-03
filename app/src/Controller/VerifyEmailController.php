<?php

declare(strict_types=1);

namespace App\Controller;

use App\Service\EmailVerificationService;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;

final class VerifyEmailController
{
    #[Route('/api/verify-email', name: 'api_verify_email', methods: ['GET'])]
    public function __invoke(Request $request, EmailVerificationService $verification): JsonResponse
    {
        $token = $request->query->all()['token'] ?? null;
        if (!is_string($token) || !preg_match('/\A[0-9a-f]{64}\z/', $token)) {
            return new JsonResponse(['error' => 'Invalid or expired verification link'], 400);
        }

        if (!$verification->verify($token)) {
            return new JsonResponse(['error' => 'Invalid or expired verification link'], 400);
        }

        return new JsonResponse(['status' => 'verified']);
    }
}
