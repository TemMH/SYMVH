<?php

declare(strict_types=1);

namespace App\Controller;

use App\Service\RegistrationService;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Component\Validator\Validator\ValidatorInterface;

final class RegistrationController
{
    #[Route('/api/register', name: 'api_register', methods: ['POST'])]
    public function __invoke(Request $request, ValidatorInterface $validator, RegistrationService $registration): JsonResponse
    {
        try {
            $data = json_decode($request->getContent(), true, 512, JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            return new JsonResponse(['error' => 'Invalid JSON'], 400);
        }

        if (!is_array($data) || !is_string($data['email'] ?? null) || !is_string($data['password'] ?? null)) {
            return new JsonResponse(['error' => 'Email and password must be strings'], 422);
        }

        $email = strtolower(trim($data['email']));
        $password = $data['password'];
        if (strlen($email) > 254 || count($validator->validate($email, [new Assert\NotBlank(), new Assert\Email()])) > 0
            || strlen($password) < 12 || strlen($password) > 72) {
            return new JsonResponse(['error' => 'Invalid email or password'], 422);
        }

        try {
            $user = $registration->register($email, $password);
        } catch (UniqueConstraintViolationException) {
            return new JsonResponse(['error' => 'Email is already registered'], 409);
        } catch (TransportExceptionInterface) {
            return new JsonResponse(['error' => 'Unable to send verification email'], 503);
        }

        return new JsonResponse([
            'id' => $user->getId(),
            'email' => $user->getEmail(),
            'emailVerificationRequired' => $registration->requiresEmailVerification(),
        ], 201);
    }
}
