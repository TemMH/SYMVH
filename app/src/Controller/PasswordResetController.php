<?php

declare(strict_types=1);

namespace App\Controller;

use App\Service\PasswordResetService;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;
use Symfony\Component\Routing\Attribute\Route;

final class PasswordResetController
{
    public function __construct(#[Autowire('%env(bool:DEMO_MODE)%')] private readonly bool $demoMode) {}

    #[Route('/api/password-reset/request', name: 'api_password_reset_request', methods: ['POST'])]
    public function request(Request $request, PasswordResetService $passwordReset, RateLimiterFactoryInterface $passwordResetAddressLimiter, RateLimiterFactoryInterface $passwordResetIpLimiter): JsonResponse
    {
        if ($this->demoMode) {
            return new JsonResponse(['error' => 'Password reset is disabled in the public demo'], 403);
        }
        try {
            $data = json_decode($request->getContent(), true, 512, JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            return new JsonResponse(['error' => 'Invalid JSON'], 400);
        }
        if (!is_array($data) || !is_string($data['email'] ?? null)) {
            return new JsonResponse(['error' => 'Email must be a string'], 422);
        }
        $address = strtolower(trim($data['email']));
        if (!$passwordResetIpLimiter->create($request->getClientIp() ?? 'unknown')->consume()->isAccepted()) {
            return new JsonResponse(['error' => 'Too many requests'], 429);
        }
        if (!$passwordResetAddressLimiter->create(hash('sha256', $address))->consume()->isAccepted()) {
            return new JsonResponse(['message' => 'If the account is eligible, a message will be sent.'], 202);
        }
        $passwordReset->request($address);
        return new JsonResponse(['message' => 'If the account is eligible, a message will be sent.'], 202);
    }

    #[Route('/api/password-reset/confirm', name: 'api_password_reset_confirm', methods: ['POST'])]
    public function confirm(Request $request, PasswordResetService $passwordReset): JsonResponse
    {
        if ($this->demoMode) {
            return new JsonResponse(['error' => 'Password reset is disabled in the public demo'], 403);
        }
        try {
            $data = json_decode($request->getContent(), true, 512, JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            return new JsonResponse(['error' => 'Invalid JSON'], 400);
        }
        if (!is_array($data) || !is_string($data['token'] ?? null) || !is_string($data['password'] ?? null) || strlen($data['password']) < 12 || strlen($data['password']) > 72) {
            return new JsonResponse(['error' => 'Invalid token or password'], 422);
        }
        if (!preg_match('/\A[0-9a-f]{64}\z/', $data['token'])) {
            return new JsonResponse(['error' => 'Invalid or expired token'], 400);
        }
        return $passwordReset->confirm($data['token'], $data['password'])
            ? new JsonResponse(['status' => 'password updated'])
            : new JsonResponse(['error' => 'Invalid or expired token'], 400);
    }
}
