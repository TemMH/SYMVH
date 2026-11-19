<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\Entity\User;
use App\Entity\Video;
use App\Message\InspectVideo;
use App\MessageHandler\InspectVideoHandler;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Process\Process;

final class VideoInspectionTest extends KernelTestCase
{
    public function testDuplicateDeliveryDoesNotStartASecondTranscode(): void
    {
        self::bootKernel();
        $container = static::getContainer();
        $db = $container->get(Connection::class);
        $otherWorker = DriverManager::getConnection($db->getParams());
        $lock = new \App\Repository\VideoProcessingLock($otherWorker);
        $id = 2147483000;
        self::assertTrue($lock->acquire($id));
        try {
            $this->expectException(\Symfony\Component\Messenger\Exception\RecoverableMessageHandlingException::class);
            $container->get(InspectVideoHandler::class)(new InspectVideo($id));
        } finally {
            $lock->release($id);
            $otherWorker->close();
        }
    }

    public function testValidAndTooLongVideoAreClassified(): void
    {
        self::bootKernel();
        $em = static::getContainer()->get(EntityManagerInterface::class);
        $handler = static::getContainer()->get(InspectVideoHandler::class);
        $directory = static::getContainer()->getParameter('kernel.project_dir').'/var/videos';
        if (!is_dir($directory)) { mkdir($directory, 0770, true); }
        $user = new User(bin2hex(random_bytes(12)).'@example.org', password_hash('correct horse battery staple', PASSWORD_DEFAULT));
        $em->persist($user);
        $videos = [];
        $files = [];
        try {
            foreach ([1 => 'ready', 901 => 'invalid'] as $seconds => $expected) {
                $name = bin2hex(random_bytes(16)).'.bin';
                $files[] = $directory.'/'.$name;
                $files[] = $directory.'/'.$name.'.mp4';
                $files[] = $directory.'/'.$name.'.jpg';
                $process = new Process(['ffmpeg', '-v', 'error', '-f', 'lavfi', '-i', 'color=s=16x16:r=1', '-t', (string) $seconds, '-c:v', 'mpeg4', '-f', 'mp4', $directory.'/'.$name]);
                $process->mustRun();
                $video = new Video($user, 'test', $name);
                $videos[] = $video;
                $em->persist($video);
                $em->flush();
                $id = $video->getId();
                self::assertNotNull($id);
                $handler(new InspectVideo($id));
                self::assertSame($expected, $video->getStatus());
                if ($expected === 'ready') {
                    self::assertFileExists($directory.'/'.$name.'.mp4');
                    $probe = new Process(['ffprobe', '-v', 'error', '-select_streams', 'v:0', '-show_entries', 'stream=codec_name', '-of', 'default=noprint_wrappers=1:nokey=1', $directory.'/'.$name.'.mp4']);
                    $probe->mustRun();
                    self::assertSame('h264', trim($probe->getOutput()));
                    self::assertFileExists($directory.'/'.$name.'.jpg');
                    $image = getimagesize($directory.'/'.$name.'.jpg');
                    self::assertIsArray($image);
                    self::assertSame(IMAGETYPE_JPEG, $image[2]);
                }
            }
        } finally {
            foreach ($videos as $video) { $em->remove($video); }
            $em->remove($user);
            $em->flush();
            foreach ($files as $file) { @unlink($file); }
        }
    }
}
