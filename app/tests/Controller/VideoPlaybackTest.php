<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use Doctrine\DBAL\Connection;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

final class VideoPlaybackTest extends WebTestCase
{
    public function testOnlyOwnerCanPlayReadyVideoAndRequestRanges(): void
    {
        $client = static::createClient();
        $db = static::getContainer()->get(Connection::class);
        $owner = bin2hex(random_bytes(8)).'@example.org';
        $other = bin2hex(random_bytes(8)).'@example.org';
        $password = 'correct horse battery staple';
        foreach ([$owner, $other] as $email) {
            $db->insert('app_user', ['email' => $email, 'password' => password_hash($password, PASSWORD_DEFAULT), 'is_verified' => true]);
        }
        $ownerId = (int) $db->fetchOne('SELECT id FROM app_user WHERE email = ?', [$owner]);
        $name = bin2hex(random_bytes(16)).'.bin';
        $path = static::getContainer()->getParameter('kernel.project_dir').'/var/videos/'.$name.'.mp4';
        file_put_contents($path, str_repeat('x', 100));
        $db->insert('video', ['owner_id' => $ownerId, 'title' => 'test', 'stored_filename' => $name, 'status' => 'queued']);
        $id = (int) $db->fetchOne('SELECT id FROM video WHERE stored_filename = ?', [$name]);
        try {
            $client->request('GET', '/api/videos/'.$id.'/play');
            self::assertResponseStatusCodeSame(401);
            $client->request('POST', '/api/login', server: ['CONTENT_TYPE' => 'application/json'], content: json_encode(['email' => $owner, 'password' => $password], JSON_THROW_ON_ERROR));
            self::assertResponseIsSuccessful();
            $client->request('GET', '/api/videos/'.$id.'/play');
            self::assertResponseStatusCodeSame(409);
            $db->executeStatement('UPDATE video SET status = ? WHERE id = ?', ['ready', $id]);
            $client->request('GET', '/api/videos/'.$id.'/play', server: ['HTTP_RANGE' => 'bytes=0-9']);
            self::assertResponseStatusCodeSame(206);
            self::assertResponseHeaderSame('Content-Range', 'bytes 0-9/100');
            self::assertResponseHeaderSame('Content-Type', 'video/mp4');
            $client->restart();
            $client->request('POST', '/api/login', server: ['CONTENT_TYPE' => 'application/json'], content: json_encode(['email' => $other, 'password' => $password], JSON_THROW_ON_ERROR));
            self::assertResponseIsSuccessful();
            $client->request('GET', '/api/videos/'.$id.'/play');
            self::assertResponseStatusCodeSame(404);
        } finally {
            $db->executeStatement('DELETE FROM video WHERE id = ?', [$id]);
            $db->executeStatement('DELETE FROM app_user WHERE email IN (?, ?)', [$owner, $other]);
            @unlink($path);
        }
    }
}
