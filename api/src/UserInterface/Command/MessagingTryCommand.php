<?php

declare(strict_types=1);

namespace App\UserInterface\Command;

use App\Application\Messaging\ClaimCoverage;
use App\Application\Messaging\CoverageReport;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

#[AsCommand(name: 'app:messaging:try', description: 'Affiche la réponse que le bot WhatsApp/Telegram donnerait à un message, sans rien envoyer')]
final class MessagingTryCommand extends Command
{
    public function __construct(private readonly ClaimCoverage $coverage)
    {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addArgument('message', InputArgument::REQUIRED, 'Information à vérifier, entre guillemets');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $started = microtime(true);
        $report = $this->coverage->forClaim((string) $input->getArgument('message'));
        $output->writeln(CoverageReport::format($report, $this->coverage->sourceNames()));
        $output->writeln('');
        $output->writeln(sprintf('<comment>(%d ms, %d article(s) proche(s))</comment>', (int) ((microtime(true) - $started) * 1000), count($report['matches'])));

        return Command::SUCCESS;
    }
}
