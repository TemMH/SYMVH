<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\Repository\CatalogPageRepository;
use App\Repository\VideoRepository;
use App\Service\CatalogService;
use App\Service\PublicVideoPresenter;
use App\Service\RedisConnectionFactory;
use Doctrine\DBAL\Connection;
use Psr\Cache\CacheItemPoolInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Cache\Adapter\RedisAdapter;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;
use Symfony\Contracts\Cache\CacheInterface;
use Symfony\Contracts\Cache\ItemInterface;

final class RedisCacheTest extends KernelTestCase
{
    public function testCatalogPoolStoresValuesInRedisWithAnExpiration(): void
    {
        self::bootKernel();
        $pool = static::getContainer()->get('cache.catalog');
        self::assertInstanceOf(CacheInterface::class, $pool);
        $connection = static::getContainer()->get(RedisConnectionFactory::class)->create();
        $key = 'integration_'.bin2hex(random_bytes(12));
        $calls = 0;
        $loader = static function (ItemInterface $item) use (&$calls): array {
            ++$calls;
            $item->expiresAfter(60);
            return [10, 20];
        };
        try {
            self::assertSame([10, 20], $pool->get($key, $loader, 0));
            $pool->get($key, $loader, 0);
            self::assertSame(1, $calls);
            $matches = $connection->keys('*'.$key.'*');
            self::assertCount(1, $matches, 'The configured cache pool must actually write to Redis');
            $ttl = $connection->ttl($matches[0]);
            self::assertGreaterThan(0, $ttl);
            self::assertLessThanOrEqual(60, $ttl);
        } finally { $pool->delete($key); }
    }

    public function testUnavailableRedisFallsBackToCurrentPostgresCatalog(): void
    {
        self::bootKernel();
        $container = static::getContainer();
        $db = $container->get(Connection::class);
        $owner = (int) $db->fetchOne('INSERT INTO app_user (email, password) VALUES (?, ?) RETURNING id', [bin2hex(random_bytes(12)).'@example.org', 'unused']);
        $id = (int) $db->fetchOne("INSERT INTO video (owner_id, title, stored_filename, status, is_public) VALUES (?, 'Available without Redis', ?, 'ready', true) RETURNING id", [$owner, bin2hex(random_bytes(16)).'.bin']);
        $connection = (new RedisConnectionFactory('redis://127.0.0.1:1', 'test'))->create();
        $cache = new RedisAdapter($connection, 'outage_'.bin2hex(random_bytes(8)));
        $catalog = new CatalogService($container->get(CatalogPageRepository::class), $container->get(VideoRepository::class), $container->get(PublicVideoPresenter::class), $cache);
        try {
            $page = $catalog->page(12, null, null, $owner);
            self::assertSame([$id], array_column($page['items'], 'id'));
            self::assertSame('Available without Redis', $page['items'][0]['title']);
            self::assertNull($page['nextBefore']);
        } finally {
            $db->delete('video', ['id' => $id]);
            $db->delete('app_user', ['id' => $owner]);
        }
    }

    public function testClearingRedisCacheDoesNotResetSharedCommentLimits(): void
    {
        self::bootKernel();
        $key = 'redis-isolation-'.bin2hex(random_bytes(12));
        $factory = static::getContainer()->get('limiter.video_comment_account');
        self::assertInstanceOf(RateLimiterFactoryInterface::class, $factory);
        $limiter = $factory->create($key);
        try {
            self::assertTrue($limiter->consume(3)->isAccepted());
            self::assertFalse($limiter->consume()->isAccepted());
            $pool = static::getContainer()->get('cache.catalog');
            self::assertInstanceOf(CacheItemPoolInterface::class, $pool);
            self::assertTrue($pool->clear());
            self::ensureKernelShutdown();
            self::bootKernel();
            $other = static::getContainer()->get('limiter.video_comment_account');
            self::assertInstanceOf(RateLimiterFactoryInterface::class, $other);
            self::assertFalse($other->create($key)->consume()->isAccepted());
        } finally { $limiter->reset(); }
    }

    public function testProductionRequiresEncryptedRedis(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        (new RedisConnectionFactory('redis://localhost', 'prod'))->create();
    }
}
