<?php
declare(strict_types=1);
namespace App\Command;
use App\Service\SearchIndexer;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

#[AsCommand(name: 'app:search:reindex', description: 'Enqueue all existing videos and creators for search indexing')]
final class SearchReindexCommand extends Command
{
    public function __construct(private readonly SearchIndexer $indexer) { parent::__construct(); }
    protected function execute(InputInterface $input, OutputInterface $output): int { $this->indexer->enqueueAll(); $output->writeln('All existing records queued for indexing.'); return Command::SUCCESS; }
}
