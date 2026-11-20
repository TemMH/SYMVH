<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use Doctrine\DBAL\Connection;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

final class CatalogCacheTest extends WebTestCase
{
    public function testCachedCatalogUpdatesAfterPublicationModerationAndCategoryChanges(): void
    {
        $client = static::createClient();
        $db = static::getContainer()->get(Connection::class);
        $owner = (int) $db->fetchOne('INSERT INTO app_user (email, password, display_name) VALUES (?, ?, ?) RETURNING id', [bin2hex(random_bytes(12)).'@example.org', 'unused', 'Original creator']);
        $ids = [];
        try {
            foreach ([true, false] as $public) $ids[] = (int) $db->fetchOne("INSERT INTO video (owner_id, title, stored_filename, status, is_public, category) VALUES (?, 'Original title', ?, 'ready', ?, 'games') RETURNING id", [$owner, bin2hex(random_bytes(16)).'.bin', $public ? 'true' : 'false']);
            $url = '/api/catalog/videos?author='.$owner.'&category=games';
            $client->request('GET', $url);
            self::assertResponseIsSuccessful();
            self::assertSame([$ids[0]], array_column(json_decode((string) $client->getResponse()->getContent(), true, flags: JSON_THROW_ON_ERROR)['items'], 'id'));
            $revision = $db->fetchOne('SELECT revision FROM catalog_cache_revision WHERE id = 1');
            $db->executeStatement("UPDATE video SET title = 'Updated title', view_count = 42 WHERE id = ?", [$ids[0]]);
            $db->executeStatement("UPDATE app_user SET display_name = 'Updated creator' WHERE id = ?", [$owner]);
            self::assertSame($revision, $db->fetchOne('SELECT revision FROM catalog_cache_revision WHERE id = 1'));
            $client->request('GET', $url);
            $page = json_decode((string) $client->getResponse()->getContent(), true, flags: JSON_THROW_ON_ERROR);
            self::assertSame('Updated title', $page['items'][0]['title']);
            self::assertSame(42, $page['items'][0]['viewCount']);
            self::assertSame('Updated creator', $page['items'][0]['author']['displayName']);
            $db->executeStatement('UPDATE video SET is_public = true WHERE id = ?', [$ids[1]]);
            $client->request('GET', $url);
            self::assertSame([$ids[1], $ids[0]], array_column(json_decode((string) $client->getResponse()->getContent(), true, flags: JSON_THROW_ON_ERROR)['items'], 'id'));
            $db->executeStatement('UPDATE video SET moderated_at = CURRENT_TIMESTAMP WHERE id = ?', [$ids[1]]);
            $client->request('GET', $url);
            self::assertSame([$ids[0]], array_column(json_decode((string) $client->getResponse()->getContent(), true, flags: JSON_THROW_ON_ERROR)['items'], 'id'));
            $db->executeStatement("UPDATE video SET category = 'sport' WHERE id = ?", [$ids[0]]);
            $client->request('GET', $url);
            self::assertSame([], json_decode((string) $client->getResponse()->getContent(), true, flags: JSON_THROW_ON_ERROR)['items']);
            $client->request('GET', '/api/catalog/videos?author='.$owner.'&category=sport');
            self::assertSame([$ids[0]], array_column(json_decode((string) $client->getResponse()->getContent(), true, flags: JSON_THROW_ON_ERROR)['items'], 'id'));
        } finally {
            foreach ($ids as $id) $db->delete('video', ['id' => $id]);
            $db->delete('app_user', ['id' => $owner]);
        }
    }
}
