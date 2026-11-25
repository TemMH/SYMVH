<?php

declare(strict_types=1);

namespace App\Command;

use App\Entity\User;
use App\Entity\Video;
use App\Enum\VideoCategory;
use App\Service\DemoMedia;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

#[AsCommand(name: 'app:demo:seed', description: 'Prepare sample creators and media for the demo catalog')]
final class SeedDemoCommand extends Command
{
    private const LOCKED_PASSWORD = '!';
    private const AUTHORS = [
        'orbit-studio' => ['Orbit Studio', 'Motion studies in color and light.', 'solar-current'],
        'field-notes' => ['Field Notes', 'Quiet visual experiments inspired by cities and landscapes.', 'after-the-rain'],
    ];
    private const VIDEOS = [
        'solar-current' => ['orbit-studio', 'Solar Current', 'Warm tones rotate around a dark center in this abstract motion study.', VideoCategory::Games, 'spiral', 'c0=0x20130f:c1=0x9b3e24:c2=0xe7b87a'],
        'after-the-rain' => ['field-notes', 'After the Rain', 'Muted layers of blue and violet shift across the frame.', VideoCategory::Transport, 'radial', 'c0=0x101c28:c1=0x2d6676:c2=0xd7b5ce'],
        'desert-signal' => ['orbit-studio', 'Desert Signal', 'A study in sand, copper, and geometric repetition.', VideoCategory::Games, 'square', 'c0=0x241c19:c1=0x846746:c2=0xdac399'],
        'night-transit' => ['field-notes', 'Night Transit', 'A midnight palette inspired by passing city lights.', VideoCategory::Transport, 'circular', 'c0=0x16182c:c1=0x463d68:c2=0xe2a46b'],
    ];

    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly DemoMedia $media,
        #[Autowire('%env(bool:DEMO_MODE)%')] private readonly bool $demoMode,
    ) {
        parent::__construct();
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        if (!$this->demoMode) {
            $output->writeln('<error>Enable DEMO_MODE on the demo stack before seeding it.</error>');

            return Command::FAILURE;
        }

        $samples = [];
        $profiles = [];
        $bytes = 0;
        foreach (self::VIDEOS as $slug => [,,,, $gradient, $colors]) {
            $samples[$slug] = $this->media->video($slug, $gradient, $colors);
            $bytes += $samples[$slug]['bytes'];
        }
        foreach (self::AUTHORS as $slug => [,, $leadVideo]) {
            $profiles[$slug] = $this->media->profile($slug, $samples[$leadVideo]['filename']);
            $bytes += $profiles[$slug]['bytes'];
        }

        if ($input->getOption('media-only')) {
            $output->writeln(sprintf('Demo files ready: %.2f MiB.', $bytes / (1024 * 1024)));

            return Command::SUCCESS;
        }

        $this->em->wrapInTransaction(function () use ($samples, $profiles): void {
            $this->em->getConnection()->executeQuery("SELECT pg_advisory_xact_lock(hashtext('kpac.demo.seed'))")->free();
            $authors = [];
            foreach (self::AUTHORS as $slug => [$name, $bio]) {
                $authors[$slug] = $this->author($slug, $name, $bio);
            }

            foreach (self::VIDEOS as $slug => [$author, $title, $description, $category]) {
                $sample = $samples[$slug];
                $this->addVideo($authors[$author], $title, $description, $category, $sample['filename'], $sample['duration']);
            }

            foreach ($profiles as $slug => $profile) {
                $author = $authors[$slug];
                $author->setAvatarFilename($author->getAvatarFilename() ?? $profile['avatar']);
                $author->setCoverFilename($author->getCoverFilename() ?? $profile['cover']);
            }
        });

        $output->writeln(sprintf('Demo media ready: %d creators, %d videos, %.2f MiB.', count(self::AUTHORS), count(self::VIDEOS), $bytes / (1024 * 1024)));

        return Command::SUCCESS;
    }

    protected function configure(): void
    {
        $this->addOption('media-only', null, InputOption::VALUE_NONE, 'Generate the demo files without writing to the database');
    }

    private function author(string $slug, string $name, string $bio): User
    {
        $email = $slug.'@kpac-demo.invalid';
        $author = $this->em->getRepository(User::class)->findOneBy(['email' => $email]);
        if ($author !== null) {
            if ($author->getPassword() !== self::LOCKED_PASSWORD) {
                throw new \RuntimeException('Demo profile conflicts with an existing account: '.$email);
            }

            return $author;
        }

        $author = new User($email, self::LOCKED_PASSWORD);
        $author->setProfile($name, $bio);
        $this->em->persist($author);

        return $author;
    }

    private function addVideo(User $author, string $title, string $description, VideoCategory $category, string $filename, float $duration): void
    {
        $existing = $this->em->getRepository(Video::class)->findOneBy(['storedFilename' => $filename]);
        if ($existing !== null) {
            if ($existing->getOwner() !== $author) {
                throw new \RuntimeException('Demo video conflicts with an existing video: '.$filename);
            }

            return;
        }

        $video = new Video($author, $title, $filename, $description, $category->value);
        $video->markReady($duration);
        $video->publish();
        $this->em->persist($video);
    }
}
