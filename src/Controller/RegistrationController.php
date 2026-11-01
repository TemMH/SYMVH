<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\User;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Component\Validator\Validator\ValidatorInterface;

final class RegistrationController
{
    #[Route('/api/register', name: 'api_register', methods: ['POST'])]
    public function __invoke(Request $request, EntityManagerInterface $em, ValidatorInterface $validator): JsonResponse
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

        $hash = password_hash($password, PASSWORD_DEFAULT);
        $user = new User($email, $hash);
        $em->persist($user);
        try {
            $em->flush();
        } catch (UniqueConstraintViolationException) {
            return new JsonResponse(['error' => 'Email is already registered'], 409);
        }

        return new JsonResponse(['id' => $user->getId(), 'email' => $user->getEmail()], 201);
    }
}
