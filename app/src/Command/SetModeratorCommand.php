<?php

declare(strict_types=1);

namespace App\Command;

use Doctrine\DBAL\Connection;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

#[AsCommand(name: 'app:moderator', description: 'Grant or revoke the moderator role')]
final class SetModeratorCommand extends Command
{
    public function __construct(private readonly Connection $db) { parent::__construct(); }

    protected function configure(): void
    {
        $this->addArgument('email', InputArgument::REQUIRED, 'User email')
            ->addOption('revoke', null, InputOption::VALUE_NONE, 'Remove moderator access');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $email = strtolower(trim((string) $input->getArgument('email')));
        $enabled = !$input->getOption('revoke');
        $count = $this->db->executeStatement('UPDATE app_user SET is_moderator = ? WHERE email = ?', [$enabled, $email], [\Doctrine\DBAL\ParameterType::BOOLEAN, \Doctrine\DBAL\ParameterType::STRING]);
        if ($count === 0) {
            $output->writeln('User not found.');
            return Command::FAILURE;
        }
        $output->writeln($enabled ? 'Moderator access granted.' : 'Moderator access revoked.');
        return Command::SUCCESS;
    }
}
