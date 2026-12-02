<?php

declare(strict_types=1);

namespace App\Crawler\Command;

use App\Application\Write\RunCrawl\RunCrawlCommand;
use App\Application\Write\RunCrawl\RunCrawlHandler;
use App\Crawler\CrawlRunner;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

#[AsCommand(name: 'app:crawler:run', description: 'Lance une collecte d’articles depuis le catalogue de sources')]
final class CrawlCommand extends Command
{
    public function __construct(private readonly RunCrawlHandler $handler, private readonly CrawlRunner $runner)
    {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addOption('limit', null, InputOption::VALUE_REQUIRED, 'Nombre max d’articles', '50')
            ->addOption('source', null, InputOption::VALUE_REQUIRED, 'Filtrer une sourceId', null)
            ->addOption('historique', null, InputOption::VALUE_NONE, 'Remonter les archives (flux paginés, sitemaps) pour récupérer le plus d’articles possible')
            ->addOption('pages', null, InputOption::VALUE_REQUIRED, 'Pages de flux à remonter par source (avec --historique)', '15');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $limit = max(1, (int) $input->getOption('limit'));
        $source = $input->getOption('source');
        $sourceId = is_string($source) && '' !== trim($source) ? trim($source) : null;

        if ($input->getOption('historique')) {
            $result = $this->runner->backfill($limit, $sourceId, max(1, (int) $input->getOption('pages')));
            $output->writeln(json_encode($result, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE) ?: '{}');

            return Command::SUCCESS;
        }

        $result = ($this->handler)(new RunCrawlCommand($limit, $sourceId));
        $output->writeln(json_encode($result, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE) ?: '{}');

        return 'completed' === ($result['status'] ?? '') ? Command::SUCCESS : Command::FAILURE;
    }
}
