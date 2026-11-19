<?php

declare(strict_types=1);

namespace App\Command;

use App\Repository\OutboxRepository;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(name: 'app:outbox:status', description: 'Show PostgreSQL outbox backlog and failed messages')]
final class OutboxStatusCommand extends Command
{
    public function __construct(private readonly OutboxRepository $outbox) { parent::__construct(); }
    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $rows = $this->outbox->status();
        if ($rows === []) $io->success('Outbox and failed queue are empty.');
        else $io->table(['Queue', 'Pending', 'Oldest (UTC)'], array_map(static fn (array $row): array => array_values($row), $rows));
        return Command::SUCCESS;
    }
}
