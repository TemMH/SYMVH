<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use Doctrine\DBAL\Connection;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

final class VideoCatalogTest extends WebTestCase
{
    public function testAcceleratedPlaybackHandsOffOnlyAvailablePublicFiles(): void
    {
        $previous = $_ENV['VIDEO_ACCEL_ENABLED'] ?? null;
        $_ENV['VIDEO_ACCEL_ENABLED'] = '1';
        $db = $owner = $video = $path = null;
        try {
            $client = static::createClient();
            $db = static::getContainer()->get(Connection::class);
            $owner = (int) $db->fetchOne(
                'INSERT INTO app_user (email, password) VALUES (?, ?) RETURNING id',
                [bin2hex(random_bytes(12)).'@example.org', 'unused'],
            );
            $filename = bin2hex(random_bytes(16)).'.bin';
            $video = (int) $db->fetchOne(
                "INSERT INTO video (owner_id, title, stored_filename, status, is_public) VALUES (?, ?, ?, 'ready', true) RETURNING id",
                [$owner, 'Accelerated playback', $filename],
            );
            $directory = static::getContainer()->getParameter('kernel.project_dir').'/var/videos';
            if (!is_dir($directory)) {
                mkdir($directory, 0770, true);
            }
            $path = $directory.'/'.$filename.'.mp4';
            $url = '/api/catalog/videos/'.$video.'/play';

            $client->request('GET', $url);
            self::assertResponseStatusCodeSame(404);
            self::assertFalse($client->getResponse()->headers->has('X-Accel-Redirect'));

            file_put_contents($path, 'test video');
            $client->request('GET', $url, server: ['HTTP_RANGE' => 'bytes=0-2']);
            self::assertResponseStatusCodeSame(200);
            self::assertResponseHeaderSame('X-Accel-Redirect', '/_internal/video/'.$filename.'.mp4');
            self::assertSame('', $client->getResponse()->getContent());

            $db->executeStatement('UPDATE video SET moderated_at = CURRENT_TIMESTAMP WHERE id = ?', [$video]);
            $client->request('GET', $url);
            self::assertResponseStatusCodeSame(404);
            self::assertFalse($client->getResponse()->headers->has('X-Accel-Redirect'));

            $db->executeStatement('UPDATE video SET moderated_at = NULL, is_public = false WHERE id = ?', [$video]);
            $client->request('GET', $url);
            self::assertResponseStatusCodeSame(404);
            self::assertFalse($client->getResponse()->headers->has('X-Accel-Redirect'));
        } finally {
            if ($previous === null) {
                unset($_ENV['VIDEO_ACCEL_ENABLED']);
            } else {
                $_ENV['VIDEO_ACCEL_ENABLED'] = $previous;
            }
            if ($video !== null) {
                $db->delete('video', ['id' => $video]);
            }
            if ($owner !== null) {
                $db->delete('app_user', ['id' => $owner]);
            }
            if ($path !== null && is_file($path)) {
                unlink($path);
            }
        }
    }

    public function testCannotPublishSomeoneElsesVideoOrUnreadyVideo(): void
    {
        $client = static::createClient();
        $db = static::getContainer()->get(Connection::class);
        $owner = bin2hex(random_bytes(12)).'@example.org';
        $other = bin2hex(random_bytes(12)).'@example.org';
        foreach ([$owner, $other] as $email) {
            $db->insert('app_user', ['email' => $email, 'password' => password_hash('correct horse battery staple', PASSWORD_DEFAULT), 'is_verified' => true]);
        }
        $ownerId = (int) $db->fetchOne('SELECT id FROM app_user WHERE email = ?', [$owner]);
        $filename = bin2hex(random_bytes(16)).'.bin';
        $db->insert('video', ['owner_id' => $ownerId, 'title' => 'Not ready', 'stored_filename' => $filename, 'status' => 'queued']);
        $id = (int) $db->fetchOne('SELECT id FROM video WHERE stored_filename = ?', [$filename]);
        try {
            $client->request('POST', '/api/login', server: ['CONTENT_TYPE' => 'application/json'], content: json_encode(['email' => $owner, 'password' => 'correct horse battery staple'], JSON_THROW_ON_ERROR));
            $client->request('GET', '/api/me');
            $me = json_decode((string) $client->getResponse()->getContent(), true, flags: JSON_THROW_ON_ERROR);
            $client->request('POST', '/api/videos/'.$id.'/publication', server: ['HTTP_X_CSRF_TOKEN' => $me['videoCsrfToken']]);
            self::assertResponseStatusCodeSame(409);
            $client->restart();
            $client->request('POST', '/api/login', server: ['CONTENT_TYPE' => 'application/json'], content: json_encode(['email' => $other, 'password' => 'correct horse battery staple'], JSON_THROW_ON_ERROR));
            $client->request('GET', '/api/me');
            $me = json_decode((string) $client->getResponse()->getContent(), true, flags: JSON_THROW_ON_ERROR);
            $client->request('POST', '/api/videos/'.$id.'/publication', server: ['HTTP_X_CSRF_TOKEN' => $me['videoCsrfToken']]);
            self::assertResponseStatusCodeSame(404);
            $client->request('GET', '/api/catalog/videos/'.$id);
            self::assertResponseStatusCodeSame(404);
        } finally {
            $db->executeStatement('DELETE FROM video WHERE id = ?', [$id]);
            $db->executeStatement('DELETE FROM app_user WHERE email IN (?, ?)', [$owner, $other]);
        }
    }

    public function testCatalogPaginatesOnlyPublicReadyVideos(): void
    {
        $client = static::createClient();
        $db = static::getContainer()->get(Connection::class);
        $email = bin2hex(random_bytes(12)).'@example.org';
        $db->insert('app_user', ['email' => $email, 'password' => password_hash('correct horse battery staple', PASSWORD_DEFAULT), 'is_verified' => true]);
        $ownerId = (int) $db->fetchOne('SELECT id FROM app_user WHERE email = ?', [$email]);
        $ids = [];
        try {
            foreach ([['ready', true], ['ready', true], ['queued', true], ['ready', false]] as [$status, $public]) {
                $name = bin2hex(random_bytes(16)).'.bin';
                $db->insert('video', ['owner_id' => $ownerId, 'title' => 'catalog', 'stored_filename' => $name, 'status' => $status, 'is_public' => $public ? 'true' : 'false']);
                $ids[] = (int) $db->fetchOne('SELECT id FROM video WHERE stored_filename = ?', [$name]);
            }
            $client->request('GET', '/api/catalog/videos?limit=1');
            self::assertResponseIsSuccessful();
            $first = json_decode((string) $client->getResponse()->getContent(), true, flags: JSON_THROW_ON_ERROR);
            self::assertSame($ids[1], $first['items'][0]['id']);
            self::assertSame($ids[1], $first['nextBefore']);
            $client->request('GET', '/api/catalog/videos?limit=1&before='.$first['nextBefore']);
            self::assertResponseIsSuccessful();
            $second = json_decode((string) $client->getResponse()->getContent(), true, flags: JSON_THROW_ON_ERROR);
            self::assertSame($ids[0], $second['items'][0]['id']);
            $client->request('GET', '/api/catalog/videos/'.$ids[2]);
            self::assertResponseStatusCodeSame(404);
            $client->request('GET', '/api/catalog/videos/'.$ids[3]);
            self::assertResponseStatusCodeSame(404);
            $client->request('GET', '/api/catalog/videos?limit=0');
            self::assertResponseStatusCodeSame(400);
        } finally {
            $db->executeStatement('DELETE FROM video WHERE owner_id = ?', [$ownerId]);
            $db->executeStatement('DELETE FROM app_user WHERE id = ?', [$ownerId]);
        }
    }

    public function testCatalogFiltersByAuthorAndPaginatesPublicReadyVideos(): void
    {
        $client = static::createClient();
        $db = static::getContainer()->get(Connection::class);
        $emails = [bin2hex(random_bytes(12)).'@example.org', bin2hex(random_bytes(12)).'@example.org'];
        $owners = [];
        try {
            foreach ($emails as $email) {
                $db->insert('app_user', ['email' => $email, 'password' => 'unused', 'is_verified' => true]);
                $owners[] = (int) $db->fetchOne('SELECT id FROM app_user WHERE email = ?', [$email]);
            }
            $ids = [];
            foreach ([[$owners[0], 'ready', true], [$owners[0], 'ready', true], [$owners[0], 'queued', true], [$owners[0], 'ready', false], [$owners[1], 'ready', true]] as [$owner, $status, $public]) {
                $filename = bin2hex(random_bytes(16)).'.bin';
                $db->insert('video', ['owner_id' => $owner, 'title' => 'Author video', 'stored_filename' => $filename, 'status' => $status, 'is_public' => $public ? 'true' : 'false']);
                $ids[] = (int) $db->fetchOne('SELECT id FROM video WHERE stored_filename = ?', [$filename]);
            }
            $client->request('GET', '/api/users/'.$owners[0].'/profile');
            self::assertResponseIsSuccessful();
            self::assertSame(2, json_decode((string) $client->getResponse()->getContent(), true, flags: JSON_THROW_ON_ERROR)['videoCount']);
            $client->request('GET', '/api/catalog/videos?author='.$owners[0].'&limit=1');
            self::assertResponseIsSuccessful();
            $first = json_decode((string) $client->getResponse()->getContent(), true, flags: JSON_THROW_ON_ERROR);
            self::assertSame($ids[1], $first['items'][0]['id']);
            self::assertSame($ids[1], $first['nextBefore']);
            $client->request('GET', '/api/catalog/videos?author='.$owners[0].'&limit=1&before='.$first['nextBefore']);
            $second = json_decode((string) $client->getResponse()->getContent(), true, flags: JSON_THROW_ON_ERROR);
            self::assertSame($ids[0], $second['items'][0]['id']);
            self::assertNull($second['nextBefore']);
            $client->request('GET', '/api/catalog/videos?author=0');
            self::assertResponseStatusCodeSame(400);
        } finally {
            foreach ($owners as $owner) {
                $db->executeStatement('DELETE FROM video WHERE owner_id = ?', [$owner]);
                $db->executeStatement('DELETE FROM app_user WHERE id = ?', [$owner]);
            }
        }
    }

    public function testOwnerPublishesReadyVideoAndCanWithdrawIt(): void
    {
        $client = static::createClient();
        $db = static::getContainer()->get(Connection::class);
        $email = bin2hex(random_bytes(12)).'@example.org';
        $db->insert('app_user', ['email' => $email, 'password' => password_hash('correct horse battery staple', PASSWORD_DEFAULT), 'is_verified' => true]);
        $ownerId = (int) $db->fetchOne('SELECT id FROM app_user WHERE email = ?', [$email]);
        $filename = bin2hex(random_bytes(16)).'.bin';
        $directory = static::getContainer()->getParameter('kernel.project_dir').'/var/videos';
        if (!is_dir($directory)) { mkdir($directory, 0770, true); }
        $path = $directory.'/'.$filename.'.mp4';
        $thumbnail = $directory.'/'.$filename.'.jpg';
        file_put_contents($path, str_repeat('x', 100));
        file_put_contents($thumbnail, 'test thumbnail');
        $db->insert('video', ['owner_id' => $ownerId, 'title' => 'Test public video', 'stored_filename' => $filename, 'status' => 'ready', 'duration_seconds' => 10, 'description' => 'Video description', 'category' => 'games']);
        $id = (int) $db->fetchOne('SELECT id FROM video WHERE stored_filename = ?', [$filename]);
        try {
            $client->request('GET', '/api/catalog/videos/'.$id);
            self::assertResponseStatusCodeSame(404);
            $client->request('GET', '/api/catalog/videos/'.$id.'/play');
            self::assertResponseStatusCodeSame(404);
            $client->request('GET', '/api/catalog/videos/'.$id.'/thumbnail');
            self::assertResponseStatusCodeSame(404);

            $client->request('POST', '/api/videos/'.$id.'/publication');
            self::assertResponseStatusCodeSame(401);
            $client->request('POST', '/api/login', server: ['CONTENT_TYPE' => 'application/json'], content: json_encode(['email' => $email, 'password' => 'correct horse battery staple'], JSON_THROW_ON_ERROR));
            self::assertResponseIsSuccessful();
            $client->request('GET', '/api/me');
            $me = json_decode((string) $client->getResponse()->getContent(), true, flags: JSON_THROW_ON_ERROR);
            $client->request('POST', '/api/videos/'.$id.'/publication');
            self::assertResponseStatusCodeSame(403);
            $client->request('POST', '/api/videos/'.$id.'/publication', server: ['HTTP_X_CSRF_TOKEN' => $me['videoCsrfToken']]);
            self::assertResponseIsSuccessful();
            $publicationUrl = '/api/videos/'.$id.'/publication';
            $shortsUrl = '/api/catalog/videos?shorts=1&author='.$ownerId;
            $publicationHeaders = ['HTTP_X_CSRF_TOKEN' => $me['videoCsrfToken'], 'CONTENT_TYPE' => 'application/json'];
            $client->request('GET', $shortsUrl);
            self::assertJsonStringEqualsJsonString('{"items":[],"nextBefore":null}', (string) $client->getResponse()->getContent());
            $db->executeStatement('UPDATE video SET duration_seconds = 60, duration_milliseconds = 60000 WHERE id = ?', [$id]);
            $client->request('POST', $publicationUrl, server: $publicationHeaders, content: '{"showInShorts":true}');
            self::assertResponseStatusCodeSame(422);
            $db->executeStatement('UPDATE video SET duration_milliseconds = 59999 WHERE id = ?', [$id]);
            $client->request('POST', $publicationUrl, server: $publicationHeaders, content: '{"showInShorts":true}');
            self::assertResponseIsSuccessful();
            $client->request('GET', $shortsUrl);
            self::assertResponseIsSuccessful();
            self::assertSame($id, json_decode((string) $client->getResponse()->getContent(), true, flags: JSON_THROW_ON_ERROR)['items'][0]['id']);
            $client->restart();

            $client->request('GET', '/api/catalog/videos?limit=1');
            self::assertResponseIsSuccessful();
            $page = json_decode((string) $client->getResponse()->getContent(), true, flags: JSON_THROW_ON_ERROR);
            self::assertSame($id, $page['items'][0]['id']);
            self::assertArrayNotHasKey('email', $page['items'][0]['author']);
            $client->request('GET', '/api/catalog/videos/'.$id);
            self::assertResponseIsSuccessful();
            self::assertSame('Test public video', json_decode((string) $client->getResponse()->getContent(), true, flags: JSON_THROW_ON_ERROR)['title']);
            $details = json_decode((string) $client->getResponse()->getContent(), true, flags: JSON_THROW_ON_ERROR);
            self::assertSame('Video description', $details['description']);
            self::assertSame('games', $details['category']);
            self::assertSame('/api/catalog/videos/'.$id.'/thumbnail', $details['thumbnailUrl']);
            $client->request('GET', '/api/catalog/videos/'.$id.'/thumbnail');
            self::assertResponseIsSuccessful();
            self::assertResponseHeaderSame('Content-Type', 'image/jpeg');
            $client->request('GET', '/api/catalog/videos?category=games&limit=1');
            self::assertResponseIsSuccessful();
            self::assertSame($id, json_decode((string) $client->getResponse()->getContent(), true, flags: JSON_THROW_ON_ERROR)['items'][0]['id']);
            $client->request('GET', '/api/catalog/videos?category=unknown');
            self::assertResponseStatusCodeSame(400);
            $client->request('GET', '/api/catalog/videos/'.$id.'/play', server: ['HTTP_RANGE' => 'bytes=0-9']);
            self::assertResponseStatusCodeSame(206);
            self::assertResponseHeaderSame('Content-Range', 'bytes 0-9/100');

            $client->request('POST', '/api/login', server: ['CONTENT_TYPE' => 'application/json'], content: json_encode(['email' => $email, 'password' => 'correct horse battery staple'], JSON_THROW_ON_ERROR));
            self::assertResponseIsSuccessful();
            $client->request('GET', '/api/me');
            $me = json_decode((string) $client->getResponse()->getContent(), true, flags: JSON_THROW_ON_ERROR);
            $client->request('DELETE', '/api/videos/'.$id.'/publication', server: ['HTTP_X_CSRF_TOKEN' => $me['videoCsrfToken']]);
            self::assertResponseIsSuccessful();
            $client->restart();
            $client->request('GET', '/api/catalog/videos/'.$id.'/play');
            self::assertResponseStatusCodeSame(404);
            $client->request('GET', '/api/catalog/videos/'.$id.'/thumbnail');
            self::assertResponseStatusCodeSame(404);
            $client->request('GET', $shortsUrl);
            self::assertJsonStringEqualsJsonString('{"items":[],"nextBefore":null}', (string) $client->getResponse()->getContent());
        } finally {
            $db->executeStatement('DELETE FROM video WHERE id = ?', [$id]);
            $db->executeStatement('DELETE FROM app_user WHERE id = ?', [$ownerId]);
            @unlink($path);
            @unlink($thumbnail);
        }
    }
}
