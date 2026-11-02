<?php

declare(strict_types=1);

namespace App\Controller;

use Doctrine\DBAL\Connection;
use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\Email;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;
use Symfony\Component\Routing\Attribute\Route;

final class PasswordResetController
{
    #[Route('/api/password-reset/request', name: 'api_password_reset_request', methods: ['POST'])]
    public function request(Request $request, Connection $db, MailerInterface $mailer, LoggerInterface $logger, RateLimiterFactoryInterface $passwordResetAddressLimiter, RateLimiterFactoryInterface $passwordResetIpLimiter, #[Autowire('%env(APP_BASE_URL)%')] string $baseUrl): JsonResponse
    {
        try { $data = json_decode($request->getContent(), true, 512, JSON_THROW_ON_ERROR); }
        catch (\JsonException) { return new JsonResponse(['error' => 'Invalid JSON'], 400); }
        if (!is_array($data) || !is_string($data['email'] ?? null)) { return new JsonResponse(['error' => 'Email must be a string'], 422); }
        $address = strtolower(trim($data['email']));
        if (!$passwordResetIpLimiter->create($request->getClientIp() ?? 'unknown')->consume()->isAccepted()) {
            return new JsonResponse(['error' => 'Too many requests'], 429);
        }
        if (!$passwordResetAddressLimiter->create(hash('sha256', $address))->consume()->isAccepted()) {
            return new JsonResponse(['message' => 'If the account is eligible, a message will be sent.'], 202);
        }
        $user = $db->fetchAssociative('SELECT id, email FROM app_user WHERE email = ? AND is_verified = TRUE', [$address]);
        if ($user !== false) {
            $token = bin2hex(random_bytes(32));
            try {
                $db->transactional(static function (Connection $db) use ($user, $token, $mailer, $baseUrl): void {
                    $db->executeStatement('UPDATE app_user SET password_reset_token_hash = ?, password_reset_expires_at = ? WHERE id = ?', [hash('sha256', $token), (new \DateTimeImmutable('+1 hour', new \DateTimeZone('UTC')))->format('Y-m-d H:i:s'), $user['id']]);
                    $url = rtrim($baseUrl, '/').'/reset-password?token='.$token;
                    $mailer->send((new Email())->from('no-reply@example.com')->to($user['email'])->subject('Reset your password')->text("Reset your password within one hour:\n\n".$url));
                });
            } catch (TransportExceptionInterface $error) { $logger->error('Could not send password reset email', ['exception' => $error]); }
        }
        return new JsonResponse(['message' => 'If the account is eligible, a message will be sent.'], 202);
    }

    #[Route('/api/password-reset/confirm', name: 'api_password_reset_confirm', methods: ['POST'])]
    public function confirm(Request $request, Connection $db): JsonResponse
    {
        try { $data = json_decode($request->getContent(), true, 512, JSON_THROW_ON_ERROR); }
        catch (\JsonException) { return new JsonResponse(['error' => 'Invalid JSON'], 400); }
        if (!is_array($data) || !is_string($data['token'] ?? null) || !is_string($data['password'] ?? null) || strlen($data['password']) < 12 || strlen($data['password']) > 72) {
            return new JsonResponse(['error' => 'Invalid token or password'], 422);
        }
        if (!preg_match('/\A[0-9a-f]{64}\z/', $data['token'])) { return new JsonResponse(['error' => 'Invalid or expired token'], 400); }
        $changed = $db->executeStatement('UPDATE app_user SET password = ?, password_reset_token_hash = NULL, password_reset_expires_at = NULL WHERE password_reset_token_hash = ? AND password_reset_expires_at > ?', [password_hash($data['password'], PASSWORD_DEFAULT), hash('sha256', $data['token']), (new \DateTimeImmutable('now', new \DateTimeZone('UTC')))->format('Y-m-d H:i:s')]);
        return $changed === 1 ? new JsonResponse(['status' => 'password updated']) : new JsonResponse(['error' => 'Invalid or expired token'], 400);
    }
}
