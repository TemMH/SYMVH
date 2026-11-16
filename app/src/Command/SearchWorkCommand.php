<?php
declare(strict_types=1);
namespace App\Command;
use App\Service\ElasticsearchGateway;
use App\Service\SearchIndexer;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

#[AsCommand(name: 'app:search:work', description: 'Synchronize durable search updates; retry outages without losing updates')]
final class SearchWorkCommand extends Command
{
    public function __construct(private readonly SearchIndexer $indexer, private readonly ElasticsearchGateway $search) { parent::__construct(); }
    protected function configure(): void { $this->addOption('once', null, InputOption::VALUE_NONE, 'Drain the current backlog and exit'); }
    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        do {
            try {
                $this->search->ensureIndex();
                $worked = $this->indexer->runOne();
                if (!$worked && $input->getOption('once')) return Command::SUCCESS;
                if (!$worked) sleep(2);
            } catch (\Throwable $error) {
                $output->writeln('<error>Search synchronization failed: '.$error->getMessage().'</error>');
                if ($input->getOption('once')) return Command::FAILURE;
                sleep(5);
            }
        } while (true);
    }
}
