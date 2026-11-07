<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use Doctrine\DBAL\Connection;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpFoundation\File\UploadedFile;

final class ProfileTest extends WebTestCase
{
    public function testOwnerCanEditAndPublicProfileHidesEmail(): void
    {
        $client = static::createClient();
        $db = static::getContainer()->get(Connection::class);
        $email = bin2hex(random_bytes(12)).'@example.org';
        $db->insert('app_user', ['email' => $email, 'password' => password_hash('correct horse battery staple', PASSWORD_DEFAULT), 'is_verified' => true]);
        $id = (int) $db->fetchOne('SELECT id FROM app_user WHERE email = ?', [$email]);
        try {
            $body = json_encode(['displayName' => 'Автор', 'bio' => 'О себе'], JSON_THROW_ON_ERROR);
            $client->request('PATCH', '/api/me/profile', server: ['CONTENT_TYPE' => 'application/json'], content: $body);
            self::assertResponseStatusCodeSame(401);
            $client->request('POST', '/api/login', server: ['CONTENT_TYPE' => 'application/json'], content: json_encode(['email' => $email, 'password' => 'correct horse battery staple'], JSON_THROW_ON_ERROR));
            self::assertResponseIsSuccessful();
            $client->request('GET', '/api/me');
            $me = json_decode((string) $client->getResponse()->getContent(), true, flags: JSON_THROW_ON_ERROR);
            $client->request('POST', '/api/me/cover');
            self::assertResponseStatusCodeSame(403);
            $invalidCover = tempnam(sys_get_temp_dir(), 'cover');
            self::assertIsString($invalidCover);
            file_put_contents($invalidCover, 'not an image');
            $client->request('POST', '/api/me/cover', files: ['cover' => new UploadedFile($invalidCover, 'cover.png', 'image/png', null, true)], server: ['HTTP_X_CSRF_TOKEN' => $me['profileCsrfToken']]);
            self::assertResponseStatusCodeSame(422);
            @unlink($invalidCover);
            $cover = tempnam(sys_get_temp_dir(), 'cover');
            self::assertIsString($cover);
            file_put_contents($cover, base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+jRZkAAAAASUVORK5CYII=', true));
            $client->request('POST', '/api/me/cover', files: ['cover' => new UploadedFile($cover, 'cover.png', 'image/png', null, true)], server: ['HTTP_X_CSRF_TOKEN' => $me['profileCsrfToken']]);
            self::assertResponseIsSuccessful();
            self::assertSame('/api/users/'.$id.'/cover', json_decode((string) $client->getResponse()->getContent(), true, flags: JSON_THROW_ON_ERROR)['coverUrl']);
            $client->request('GET', '/api/users/'.$id.'/cover');
            self::assertResponseIsSuccessful();
            self::assertResponseHeaderSame('Content-Type', 'image/png');
            $client->request('PATCH', '/api/me/profile', server: ['CONTENT_TYPE' => 'application/json'], content: $body);
            self::assertResponseStatusCodeSame(403);
            $client->request('PATCH', '/api/me/profile', server: ['CONTENT_TYPE' => 'application/json', 'HTTP_X_CSRF_TOKEN' => $me['profileCsrfToken']], content: $body);
            self::assertResponseIsSuccessful();
            $client->request('GET', '/api/users/'.$id.'/profile');
            self::assertResponseIsSuccessful();
            $profile = json_decode((string) $client->getResponse()->getContent(), true, flags: JSON_THROW_ON_ERROR);
            self::assertSame('Автор', $profile['displayName']);
            self::assertSame('О себе', $profile['bio']);
            self::assertArrayNotHasKey('email', $profile);
            $temp = tempnam(sys_get_temp_dir(), 'avatar');
            self::assertIsString($temp);
            file_put_contents($temp, base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+jRZkAAAAASUVORK5CYII=', true));
            $client->request('POST', '/api/me/avatar', files: ['avatar' => new UploadedFile($temp, 'avatar.png', 'image/png', null, true)], server: ['HTTP_X_CSRF_TOKEN' => $me['profileCsrfToken']]);
            self::assertResponseIsSuccessful();
            $client->request('GET', '/api/users/'.$id.'/avatar');
            self::assertResponseIsSuccessful();
            self::assertResponseHeaderSame('Content-Type', 'image/png');
            $invalid = tempnam(sys_get_temp_dir(), 'avatar');
            self::assertIsString($invalid);
            file_put_contents($invalid, 'not an image');
            $client->request('POST', '/api/me/avatar', files: ['avatar' => new UploadedFile($invalid, 'fake.png', 'image/png', null, true)], server: ['HTTP_X_CSRF_TOKEN' => $me['profileCsrfToken']]);
            self::assertResponseStatusCodeSame(422);
            @unlink($invalid);
            $oversize = tempnam(sys_get_temp_dir(), 'avatar');
            self::assertIsString($oversize);
            $handle = fopen($oversize, 'wb');
            self::assertIsResource($handle);
            ftruncate($handle, 2 * 1024 * 1024 + 1);
            fclose($handle);
            $client->request('POST', '/api/me/avatar', files: ['avatar' => new UploadedFile($oversize, 'large.png', 'image/png', null, true)], server: ['HTTP_X_CSRF_TOKEN' => $me['profileCsrfToken']]);
            self::assertResponseStatusCodeSame(422);
            @unlink($oversize);
            $maxSize = tempnam(sys_get_temp_dir(), 'avatar');
            self::assertIsString($maxSize);
            file_put_contents($maxSize, base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+jRZkAAAAASUVORK5CYII=', true));
            $handle = fopen($maxSize, 'ab');
            self::assertIsResource($handle);
            ftruncate($handle, 2 * 1024 * 1024);
            fclose($handle);
            $client->request('POST', '/api/me/avatar', files: ['avatar' => new UploadedFile($maxSize, 'avatar.png', 'image/png', null, true)], server: ['HTTP_X_CSRF_TOKEN' => $me['profileCsrfToken']]);
            self::assertResponseIsSuccessful();
            $client->request('PATCH', '/api/me/profile', server: ['CONTENT_TYPE' => 'application/json', 'HTTP_X_CSRF_TOKEN' => $me['profileCsrfToken']], content: '{"displayName":""}');
            self::assertResponseStatusCodeSame(422);
        } finally {
            $filename = $db->fetchOne('SELECT avatar_filename FROM app_user WHERE email = ?', [$email]);
            if (is_string($filename)) { @unlink(static::getContainer()->getParameter('kernel.project_dir').'/var/avatars/'.$filename); }
            $coverFilename = $db->fetchOne('SELECT cover_filename FROM app_user WHERE email = ?', [$email]);
            if (is_string($coverFilename)) { @unlink(static::getContainer()->getParameter('kernel.project_dir').'/var/avatars/'.$coverFilename); }
            $db->executeStatement('DELETE FROM app_user WHERE email = ?', [$email]);
        }
    }
}
