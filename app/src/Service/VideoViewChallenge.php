<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\User;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\Session\SessionInterface;

final class VideoViewChallenge
{
    private const LIFETIME = 1800;
    private const MAX_PENDING = 40;

    public function __construct(#[Autowire('%kernel.secret%')] private readonly string $secret) {}

    public function identity(SessionInterface $session, ?User $user): string
    {
        if ($user !== null) return hash_hmac('sha256', 'user:'.$user->getId(), $this->secret);
        $identity = $session->get('video_viewer');
        if (!is_string($identity)) {
            $identity = bin2hex(random_bytes(32));
            $session->set('video_viewer', $identity);
        }
        return hash_hmac('sha256', 'guest:'.$identity, $this->secret);
    }

    public function start(SessionInterface $session, int $videoId, string $viewer): string
    {
        $now = microtime(true);
        $pending = $session->get('view_challenges', []);
        if (!is_array($pending)) $pending = [];
        $pending = array_filter($pending, static fn ($item): bool => is_array($item) && isset($item['started']) && is_numeric($item['started']) && $item['started'] > $now - self::LIFETIME);
        if (count($pending) >= self::MAX_PENDING) $pending = array_slice($pending, -self::MAX_PENDING + 1, null, true);
        $token = bin2hex(random_bytes(32));
        $pending[hash('sha256', $token)] = ['video' => $videoId, 'viewer' => $viewer, 'started' => $now];
        $session->set('view_challenges', $pending);
        return $token;
    }

    public function confirm(SessionInterface $session, int $videoId, string $viewer, string $token, float $minimumSeconds): string
    {
        if (!preg_match('/\A[a-f0-9]{64}\z/', $token)) return 'invalid';
        $pending = $session->get('view_challenges', []);
        if (!is_array($pending)) return 'invalid';
        $key = hash('sha256', $token);
        $item = $pending[$key] ?? null;
        if (!is_array($item) || ($item['video'] ?? null) !== $videoId || ($item['viewer'] ?? null) !== $viewer || !is_numeric($item['started'] ?? null)) return 'invalid';
        $elapsed = microtime(true) - (float) $item['started'];
        if ($elapsed > self::LIFETIME || $elapsed < 0) {
            unset($pending[$key]);
            $session->set('view_challenges', $pending);
            return 'invalid';
        }
        if ($elapsed < $minimumSeconds) return 'early';
        unset($pending[$key]);
        $session->set('view_challenges', $pending);
        return 'ok';
    }
}
