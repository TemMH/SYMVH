<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

final class ApiDocumentationTest extends WebTestCase
{
    public function testDocumentationDescribesKeyApiScenarios(): void
    {
        $client = static::createClient();
        $client->request('GET', '/api/doc.json');
        self::assertResponseIsSuccessful();
        $spec = json_decode((string) $client->getResponse()->getContent(), true, flags: JSON_THROW_ON_ERROR);

        self::assertSame('K-PAC API', $spec['info']['title']);
        self::assertSame('cookie', $spec['components']['securitySchemes']['SessionCookie']['in']);
        self::assertSame(['Authentication'], $spec['paths']['/api/login']['post']['tags']);
        self::assertSame(['Profiles'], $spec['paths']['/api/me/profile']['patch']['tags']);
        self::assertSame('binary', $spec['paths']['/api/videos']['post']['requestBody']['content']['multipart/form-data']['schema']['properties']['video']['format']);
        self::assertSame('X-CSRF-Token', $spec['paths']['/api/catalog/videos/{id}/comments']['post']['parameters'][0]['name']);
        self::assertArrayNotHasKey('/api/doc', $spec['paths']);

        $client->request('GET', '/api/doc');
        self::assertResponseIsSuccessful();
    }
}
