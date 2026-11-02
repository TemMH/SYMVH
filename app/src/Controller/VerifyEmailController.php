<?php

declare(strict_types=1);

namespace App\Controller;

use Doctrine\DBAL\Connection;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;

final class VerifyEmailController
{
    #[Route('/api/verify-email', name: 'api_verify_email', methods: ['GET'])]
    public function __invoke(Request $request, Connection $db): JsonResponse
    {
        $token = $request->query->all()['token'] ?? null;
        if (!is_string($token) || !preg_match('/\A[0-9a-f]{64}\z/', $token)) {
            return new JsonResponse(['error' => 'Invalid or expired verification link'], 400);
        }

        $updated = $db->executeStatement(
            'UPDATE app_user SET is_verified = TRUE, verification_token_hash = NULL, verification_expires_at = NULL WHERE verification_token_hash = ? AND verification_expires_at > ? AND is_verified = FALSE',
            [hash('sha256', $token), (new \DateTimeImmutable('now', new \DateTimeZone('UTC')))->format('Y-m-d H:i:s')],
        );

        if ($updated !== 1) {
            return new JsonResponse(['error' => 'Invalid or expired verification link'], 400);
        }

        return new JsonResponse(['status' => 'verified']);
    }
}
