<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\User;
use App\Service\VerificationEmailSender;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;
use Symfony\Component\Routing\Attribute\Route;

final class ResendVerificationController
{
    #[Route('/api/verification-email/resend', name: 'api_resend_verification', methods: ['POST'])]
    public function __invoke(Request $request, EntityManagerInterface $em, VerificationEmailSender $sender, LoggerInterface $logger): JsonResponse
    {
        try {
            $data = json_decode($request->getContent(), true, 512, JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            return new JsonResponse(['error' => 'Invalid JSON'], 400);
        }

        $email = is_array($data) && is_string($data['email'] ?? null) ? strtolower(trim($data['email'])) : '';
        $user = $em->getRepository(User::class)->findOneBy(['email' => $email, 'isVerified' => false]);
        if ($user instanceof User) {
            $token = bin2hex(random_bytes(32));
            try {
                $em->wrapInTransaction(static function (EntityManagerInterface $em) use ($user, $token, $sender): void {
                    $user->issueVerification($token, new \DateTimeImmutable('+24 hours', new \DateTimeZone('UTC')));
                    $em->flush();
                    $sender->send($user, $token);
                });
            } catch (TransportExceptionInterface $error) {
                $logger->error('Could not send verification email', ['exception' => $error]);
            }
        }

        return new JsonResponse(['message' => 'If the account needs verification, a message will be sent.'], 202);
    }
}
