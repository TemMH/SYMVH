<?php

declare(strict_types=1);

namespace App\Controller;

use App\Service\EmailVerificationService;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;

final class ResendVerificationController
{
    #[Route('/api/verification-email/resend', name: 'api_resend_verification', methods: ['POST'])]
    public function __invoke(Request $request, EmailVerificationService $verification, #[Autowire('%env(bool:DEMO_MODE)%')] bool $demoMode): JsonResponse
    {
        if ($demoMode) {
            return new JsonResponse(['error' => 'Email verification is disabled in the public demo'], 403);
        }

        try {
            $data = json_decode($request->getContent(), true, 512, JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            return new JsonResponse(['error' => 'Invalid JSON'], 400);
        }

        $email = is_array($data) && is_string($data['email'] ?? null) ? strtolower(trim($data['email'])) : '';
        $verification->resend($email);

        return new JsonResponse(['message' => 'If the account needs verification, a message will be sent.'], 202);
    }
}
