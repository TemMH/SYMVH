<?php
declare(strict_types=1);
namespace App\Service;

use Elastic\Elasticsearch\Client;
use Elastic\Elasticsearch\ClientBuilder;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpClient\HttpClient;
use Symfony\Component\HttpClient\Psr18Client;

final class ElasticsearchGateway
{
    private readonly Client $client;
    public readonly string $index;
    public function __construct(
        #[Autowire('%env(ELASTICSEARCH_URL)%')] string $url,
        #[Autowire('%env(ELASTICSEARCH_USER)%')] string $user,
        #[Autowire('%env(ELASTICSEARCH_PASSWORD)%')] string $password,
        #[Autowire('%env(ELASTICSEARCH_API_KEY)%')] string $apiKey,
        #[Autowire('%kernel.environment%')] string $environment,
    ) {
        if ($environment === 'prod' && (!str_starts_with($url, 'https://') || $apiKey === '')) {
            throw new \InvalidArgumentException('Production search requires HTTPS and an API key.');
        }
        $builder = ClientBuilder::create()->setHosts([$url])->setRetries(0)->setHttpClient(new Psr18Client(HttpClient::create(['timeout' => 5, 'max_duration' => 10])));
        if ($apiKey !== '') $builder->setApiKey($apiKey);
        else $builder->setBasicAuthentication($user, $password);
        $this->client = $builder->build();
        $this->index = 'kpac_search_'.$environment.'_v1';
    }
    public function ensureIndex(): void
    {
        if ($this->client->indices()->exists(['index' => $this->index])->asBool()) return;
        $text = ['type' => 'text', 'fields' => ['ru' => ['type' => 'text', 'analyzer' => 'russian'], 'en' => ['type' => 'text', 'analyzer' => 'english']]];
        try {
            $this->client->indices()->create(['index' => $this->index, 'body' => ['settings' => ['number_of_shards' => 1, 'number_of_replicas' => 0], 'mappings' => ['dynamic' => 'strict', 'properties' => ['kind' => ['type' => 'keyword'], 'entity_id' => ['type' => 'integer'], 'title' => $text, 'description' => $text, 'author' => $text]]]]);
        } catch (\Elastic\Elasticsearch\Exception\ClientResponseException $error) {
            if (!str_contains($error->getMessage(), 'resource_already_exists_exception')) throw $error;
        }
    }
    public function write(string $kind, int $id, ?array $document): void
    {
        $params = ['index' => $this->index, 'id' => $kind.'_'.$id];
        if ($document !== null) { $this->client->index($params + ['body' => $document]); return; }
        try { $this->client->delete($params); }
        catch (\Elastic\Elasticsearch\Exception\ClientResponseException $error) { if ($error->getResponse()->getStatusCode() !== 404) throw $error; }
    }
    public function search(string $query, string $kind, int $page): array
    {
        $fields = ['title^3', 'title.ru^3', 'title.en^3', 'description', 'description.ru', 'description.en', 'author^2', 'author.ru', 'author.en'];
        $response = $this->client->search([
            'index' => $this->index,
            'body' => [
                'from' => ($page - 1) * 20,
                'size' => 20,
                '_source' => ['entity_id'],
                'query' => ['bool' => [
                    'filter' => [['term' => ['kind' => $kind]]],
                    'minimum_should_match' => 1,
                    'should' => [
                        ['multi_match' => [
                            'query' => $query,
                            'fields' => $fields,
                            'type' => 'best_fields',
                            'operator' => 'and',
                            'boost' => 5,
                        ]],
                        ['multi_match' => [
                            'query' => $query,
                            'fields' => $fields,
                            'type' => 'best_fields',
                            'operator' => 'and',
                            'fuzziness' => 'AUTO',
                            'max_expansions' => 25,
                        ]],
                        ['multi_match' => [
                            'query' => $query,
                            'fields' => ['title^3', 'description', 'author^2'],
                            'type' => 'bool_prefix',
                            'operator' => 'and',
                            'fuzziness' => 'AUTO',
                            'max_expansions' => 25,
                        ]],
                    ],
                ]],
                'sort' => [['_score' => 'desc'], ['entity_id' => 'desc']],
            ],
        ]);
        return $response->asArray()['hits']['hits'];
    }
    public function refresh(): void { $this->client->indices()->refresh(['index' => $this->index]); }
}
