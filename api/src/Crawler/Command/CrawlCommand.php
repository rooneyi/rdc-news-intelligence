<?php

declare(strict_types=1);

namespace App\Crawler\Command;

use App\Application\Write\RunCrawl\RunCrawlCommand;
use App\Application\Write\RunCrawl\RunCrawlHandler;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

#[AsCommand(name: 'app:crawler:run', description: 'Lance une collecte d’articles depuis le catalogue de sources')]
final class CrawlCommand extends Command
{
    public function __construct(private readonly RunCrawlHandler $handler)
    {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addOption('limit', null, InputOption::VALUE_REQUIRED, 'Nombre max d’articles', '50')
            ->addOption('source', null, InputOption::VALUE_REQUIRED, 'Filtrer une sourceId', null);
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $limit = max(1, (int) $input->getOption('limit'));
        $source = $input->getOption('source');
        $sourceId = is_string($source) && '' !== trim($source) ? trim($source) : null;

        $result = ($this->handler)(new RunCrawlCommand($limit, $sourceId));
        $output->writeln(json_encode($result, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE) ?: '{}');

        return 'completed' === ($result['status'] ?? '') ? Command::SUCCESS : Command::FAILURE;
    }
}
