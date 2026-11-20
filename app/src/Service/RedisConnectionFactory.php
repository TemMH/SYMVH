<?php

declare(strict_types=1);

namespace App\Service;

use Symfony\Component\Cache\Adapter\RedisAdapter;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

final class RedisConnectionFactory
{
    public function __construct(#[Autowire('%env(REDIS_CACHE_DSN)%')] private readonly string $dsn, #[Autowire('%kernel.environment%')] private readonly string $environment) {}

    public function create(): \Redis
    {
        if ($this->environment === 'prod' && !str_starts_with($this->dsn, 'rediss://')) throw new \InvalidArgumentException('Production cache requires a TLS Redis endpoint');
        $connection = RedisAdapter::createConnection($this->dsn, ['class' => \Redis::class, 'lazy' => true, 'timeout' => 1, 'read_timeout' => 1, 'retry_interval' => 0]);
        if (!$connection instanceof \Redis) throw new \LogicException('Expected the native Redis client');
        return $connection;
    }
}
