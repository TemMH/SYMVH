<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\Service\ElasticsearchGateway;
use App\Service\SearchIndexer;
use App\Service\SearchService;
use App\Repository\SearchResultRepository;
use Doctrine\DBAL\Connection;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

final class SearchTest extends WebTestCase
{
    public function testSearchOutageReturnsRetryableError(): void
    {
        $client = static::createClient();
        $container = static::getContainer();
        $offline = new ElasticsearchGateway('http://127.0.0.1:1', 'elastic', 'unused', '', 'test');
        $container->set(SearchService::class, new SearchService(static fn () => $offline, $container->get(SearchResultRepository::class)));
        $client->request('GET', '/api/search?q=test');
        self::assertResponseStatusCodeSame(503);
        self::assertSame('5', $client->getResponse()->headers->get('Retry-After'));
    }

    public function testSearchRejectsInvalidInput(): void
    {
        $client = static::createClient();
        $client->request('GET', '/api/search?q=');
        self::assertResponseStatusCodeSame(400);
        foreach (['a', 'ab', '  ab  ', 'я', 'ёж'] as $shortQuery) {
            $client->request('GET', '/api/search?q='.rawurlencode($shortQuery));
            self::assertResponseStatusCodeSame(400);
        }
        $client->request('GET', '/api/search?q=test&type=invalid');
        self::assertResponseStatusCodeSame(400);
        $client->request('GET', '/api/search?q=test&page=501');
        self::assertResponseStatusCodeSame(400);
    }

    public function testRealIndexFindsPublicVideosAndCreatorsAndRechecksVisibility(): void
    {
        $client = static::createClient();
        $container = static::getContainer();
        $db = $container->get(Connection::class);
        $search = $container->get(ElasticsearchGateway::class);
        $indexer = $container->get(SearchIndexer::class);
        $search->ensureIndex();
        $videoToken = 'vid'.bin2hex(random_bytes(8));
        $creatorToken = 'creator'.bin2hex(random_bytes(8));
        $user = (int) $db->fetchOne('INSERT INTO app_user (email, password, display_name) VALUES (?, ?, ?) RETURNING id', [$creatorToken.'@example.org', 'unused test password', 'Explorer '.$creatorToken]);
        try {
            $public = (int) $db->fetchOne("INSERT INTO video (owner_id, title, description, stored_filename, status, is_public) VALUES (?, ?, 'Running foxes', ?, 'ready', true) RETURNING id", [$user, 'Космические путешествия Galactic voyage '.$videoToken, bin2hex(random_bytes(16)).'.bin']);
            $db->executeStatement("INSERT INTO video (owner_id, title, stored_filename, status, is_public) VALUES (?, ?, ?, 'ready', false)", [$user, $videoToken, bin2hex(random_bytes(16)).'.bin']);
            $db->executeStatement("INSERT INTO video (owner_id, title, stored_filename, status, is_public) VALUES (?, 'Galactic voyaje', ?, 'ready', true)", [$user, bin2hex(random_bytes(16)).'.bin']);
            $pending = (int) $db->fetchOne('SELECT COUNT(*) FROM search_outbox');
            $offline = new SearchIndexer($db, new ElasticsearchGateway('http://127.0.0.1:1', 'elastic', 'unused', '', 'test'));
            try {
                $offline->runOne();
                self::fail('An unavailable index must fail the synchronization attempt.');
            } catch (\Elastic\Elasticsearch\Exception\ElasticsearchException|\Elastic\Transport\Exception\TransportException|\Psr\Http\Client\ClientExceptionInterface) {
                self::assertSame($pending, (int) $db->fetchOne('SELECT COUNT(*) FROM search_outbox'), 'Failed indexing must leave the outbox intact.');
            }
            while ($indexer->runOne()) {}
            $search->refresh();
            $client->request('GET', '/api/search?q='.$videoToken);
            self::assertResponseIsSuccessful();
            $data = json_decode((string) $client->getResponse()->getContent(), true, flags: JSON_THROW_ON_ERROR);
            self::assertSame([$public], array_column($data['items'], 'id'));
            foreach (['Galac', 'Galactic voy', 'voygae', 'косм', 'путешесвтия'] as $query) {
                $client->request('GET', '/api/search?q='.rawurlencode($query));
                self::assertResponseIsSuccessful();
                $partial = json_decode((string) $client->getResponse()->getContent(), true, flags: JSON_THROW_ON_ERROR);
                self::assertContains($public, array_column($partial['items'], 'id'), 'Should find a video for: '.$query);
            }
            $ranked = $search->search('voyage', 'video', 1);
            self::assertSame($public, (int) $ranked[0]['_source']['entity_id'], 'An exact word must rank ahead of a typo match.');
            foreach (['Explor', 'Explroer'] as $query) {
                $client->request('GET', '/api/search?type=creator&q='.$query);
                self::assertResponseIsSuccessful();
                $creators = json_decode((string) $client->getResponse()->getContent(), true, flags: JSON_THROW_ON_ERROR);
                self::assertContains($user, array_column($creators['items'], 'id'));
            }
            $client->request('GET', '/api/search?q='.rawurlencode('путешествие'));
            $data = json_decode((string) $client->getResponse()->getContent(), true, flags: JSON_THROW_ON_ERROR);
            self::assertContains($public, array_column($data['items'], 'id'));
            $client->request('GET', '/api/search?q=run');
            $data = json_decode((string) $client->getResponse()->getContent(), true, flags: JSON_THROW_ON_ERROR);
            self::assertContains($public, array_column($data['items'], 'id'));
            $client->request('GET', '/api/search?type=creator&q='.$creatorToken);
            $data = json_decode((string) $client->getResponse()->getContent(), true, flags: JSON_THROW_ON_ERROR);
            self::assertSame([$user], array_column($data['items'], 'id'));
            $newName = 'renamed'.bin2hex(random_bytes(8));
            $db->executeStatement('UPDATE app_user SET display_name = ? WHERE id = ?', [$newName, $user]);
            while ($indexer->runOne()) {}
            $search->refresh();
            self::assertCount(1, $search->search($newName, 'creator', 1));
            self::assertSame([], $search->search($creatorToken, 'creator', 1));
            $db->executeStatement('UPDATE video SET moderated_at = CURRENT_TIMESTAMP WHERE id = ?', [$public]);
            $client->request('GET', '/api/search?q='.$videoToken);
            $data = json_decode((string) $client->getResponse()->getContent(), true, flags: JSON_THROW_ON_ERROR);
            self::assertSame([], $data['items'], 'Stale index entries must not expose moderated videos.');
            while ($indexer->runOne()) {}
            $search->refresh();
            self::assertSame([], $search->search($videoToken, 'video', 1));
            $db->executeStatement('UPDATE video SET moderated_at = NULL WHERE id = ?', [$public]);
            while ($indexer->runOne()) {}
            $search->refresh();
            self::assertCount(1, $search->search($videoToken, 'video', 1));
            $db->executeStatement('DELETE FROM video WHERE id = ?', [$public]);
            while ($indexer->runOne()) {}
            $search->refresh();
            self::assertSame([], $search->search($videoToken, 'video', 1));
        } finally {
            $db->executeStatement('DELETE FROM video WHERE owner_id = ?', [$user]);
            $db->delete('app_user', ['id' => $user]);
        }
    }
}
