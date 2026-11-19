<?php

declare(strict_types=1);

namespace App\Command;

use App\Service\OutboxRelay;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

#[AsCommand(name: 'app:outbox:work', description: 'Relay committed outbox messages to RabbitMQ with publisher confirms')]
final class OutboxWorkCommand extends Command
{
    public function __construct(private readonly OutboxRelay $relay) { parent::__construct(); }

    protected function configure(): void
    {
        $this->addOption('once', null, InputOption::VALUE_NONE, 'Drain ready messages and exit');
        $this->addOption('time-limit', null, InputOption::VALUE_REQUIRED, 'Restart after this many seconds', '3600');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $limit = filter_var($input->getOption('time-limit'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if ($limit === false) { $output->writeln('<error>time-limit must be a positive integer</error>'); return Command::INVALID; }
        $deadline = microtime(true) + $limit;
        do {
            try {
                $worked = $this->relay->runOne();
                if (!$worked && $input->getOption('once')) return Command::SUCCESS;
                if (!$worked) sleep(1);
            } catch (\Throwable $error) {
                $output->writeln('<error>Outbox delivery failed ('.$error::class.'); the message remains in PostgreSQL.</error>');
                if ($input->getOption('once')) return Command::FAILURE;
                sleep(5);
            }
        } while (microtime(true) < $deadline);
        return Command::SUCCESS;
    }
}
