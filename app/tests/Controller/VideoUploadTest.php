<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use Doctrine\DBAL\Connection;
use App\Message\InspectVideo;
use App\MessageHandler\InspectVideoHandler;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpFoundation\File\UploadedFile;

final class VideoUploadTest extends WebTestCase
{
    public function testDemoModeDisablesVideoUploadForSignedInUsers(): void
    {
        $previous = $_ENV['DEMO_MODE'] ?? null;
        $_ENV['DEMO_MODE'] = '1';
        try {
            $client = static::createClient();
            $db = static::getContainer()->get(Connection::class);
            $email = bin2hex(random_bytes(12)).'@example.org';
            $password = 'correct horse battery staple';
            $db->insert('app_user', ['email' => $email, 'password' => password_hash($password, PASSWORD_DEFAULT), 'is_verified' => true]);
            $userId = (int) $db->fetchOne('SELECT id FROM app_user WHERE email = ?', [$email]);

            $client->request('POST', '/api/login', server: ['CONTENT_TYPE' => 'application/json'], content: json_encode(['email' => $email, 'password' => $password], JSON_THROW_ON_ERROR));
            self::assertResponseIsSuccessful();
            $client->request('GET', '/api/me');
            self::assertResponseIsSuccessful();
            $me = json_decode((string) $client->getResponse()->getContent(), true, flags: JSON_THROW_ON_ERROR);

            $client->request('POST', '/api/videos', server: ['HTTP_X_CSRF_TOKEN' => $me['videoCsrfToken']]);
            self::assertResponseStatusCodeSame(403);
            self::assertJsonStringEqualsJsonString('{"error":"Video uploads are disabled in this demo"}', (string) $client->getResponse()->getContent());
            self::assertSame(0, (int) $db->fetchOne('SELECT COUNT(*) FROM video WHERE owner_id = ?', [$userId]));

            foreach (['avatar', 'cover'] as $image) {
                $client->request('POST', '/api/me/'.$image, server: ['HTTP_X_CSRF_TOKEN' => $me['profileCsrfToken']]);
                self::assertResponseStatusCodeSame(403);
                self::assertJsonStringEqualsJsonString('{"error":"Profile image uploads are disabled in the public demo"}', (string) $client->getResponse()->getContent());
            }

            $client->request('GET', '/api/demo');
            self::assertResponseIsSuccessful();
            self::assertJsonStringEqualsJsonString('{"videoUploadsEnabled":false,"profileImageUploadsEnabled":false,"passwordResetEnabled":false}', (string) $client->getResponse()->getContent());
        } finally {
            if ($previous === null) {
                unset($_ENV['DEMO_MODE']);
            } else {
                $_ENV['DEMO_MODE'] = $previous;
            }
            if (isset($db, $userId)) {
                $db->delete('app_user', ['id' => $userId]);
            }
        }
    }

    public function testUploadRequiresLoginAndCsrfAndQueuesVideo(): void
    {
        $client = static::createClient();
        $db = static::getContainer()->get(Connection::class);
        $email = bin2hex(random_bytes(12)).'@example.org';
        $db->insert('app_user', ['email' => $email, 'password' => password_hash('correct horse battery staple', PASSWORD_DEFAULT), 'is_verified' => true]);
        $userId = (int) $db->fetchOne('SELECT id FROM app_user WHERE email = ?', [$email]);
        try {
            $client->request('POST', '/api/videos');
            self::assertResponseStatusCodeSame(401);
            $client->request('POST', '/api/login', server: ['CONTENT_TYPE' => 'application/json'], content: json_encode(['email' => $email, 'password' => 'correct horse battery staple'], JSON_THROW_ON_ERROR));
            self::assertResponseIsSuccessful();
            $client->request('GET', '/api/me');
            $me = json_decode((string) $client->getResponse()->getContent(), true, flags: JSON_THROW_ON_ERROR);
            $client->request('POST', '/api/videos');
            self::assertResponseStatusCodeSame(403);
            $file = tempnam(sys_get_temp_dir(), 'video');
            self::assertIsString($file);
            file_put_contents($file, "\x00\x00\x00\x18ftypmp42\x00\x00\x00\x00mp42isom");
            $client->request('POST', '/api/videos', parameters: ['title' => 'first video', 'description' => 'Description', 'category' => 'games'], files: ['video' => new UploadedFile($file, 'video.mp4', 'video/mp4', null, true)], server: ['HTTP_X_CSRF_TOKEN' => $me['videoCsrfToken']]);
            self::assertResponseStatusCodeSame(202);
            $video = json_decode((string) $client->getResponse()->getContent(), true, flags: JSON_THROW_ON_ERROR);
            self::assertSame('queued', $video['status']);
            self::assertSame('games', $video['category']);
            self::assertSame('Description', $video['description']);
            $client->request('GET', '/api/videos/'.$video['id']);
            self::assertResponseIsSuccessful();
            self::assertSame('first video', json_decode((string) $client->getResponse()->getContent(), true, flags: JSON_THROW_ON_ERROR)['title']);
            $handler = static::getContainer()->get(InspectVideoHandler::class);
            $handler(new InspectVideo($video['id']));
            $client->request('GET', '/api/videos/'.$video['id']);
            self::assertSame('invalid', json_decode((string) $client->getResponse()->getContent(), true, flags: JSON_THROW_ON_ERROR)['status']);
            $client->request('POST', '/api/videos/'.$video['id'].'/retry', server: ['HTTP_X_CSRF_TOKEN' => $me['videoCsrfToken']]);
            self::assertResponseStatusCodeSame(202);
            self::assertSame('queued', json_decode((string) $client->getResponse()->getContent(), true, flags: JSON_THROW_ON_ERROR)['status']);
        } finally {
            if ($db->createSchemaManager()->tablesExist(['video'])) {
                $files = $db->fetchFirstColumn('SELECT stored_filename FROM video WHERE owner_id = ?', [$userId]);
                foreach ($files as $name) { @unlink(static::getContainer()->getParameter('kernel.project_dir').'/var/videos/'.$name); }
                $db->executeStatement('DELETE FROM video WHERE owner_id = ?', [$userId]);
            }
            $db->executeStatement('DELETE FROM app_user WHERE id = ?', [$userId]);
        }
    }
}
