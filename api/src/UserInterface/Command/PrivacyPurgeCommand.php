<?php

declare(strict_types=1);

namespace App\UserInterface\Command;

use Doctrine\DBAL\Connection;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * Minimisation des données : le texte des messages reçus par le bot n'est gardé que 90 jours.
 * Restent la date, le canal, la langue, la couverture et le retour « utile ? », sans contenu.
 */
#[AsCommand(name: 'app:privacy:purge', description: 'Efface le texte des messages reçus par le bot au-delà de 90 jours')]
final class PrivacyPurgeCommand extends Command
{
    public function __construct(private readonly Connection $db)
    {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addOption('days', null, InputOption::VALUE_REQUIRED, 'Durée de conservation du texte', '90');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $days = max(7, (int) $input->getOption('days'));
        $n = $this->db->executeStatement(
            "UPDATE check_requests SET query = '', chat_hash = NULL WHERE created_at < :before AND (query <> '' OR chat_hash IS NOT NULL)",
            ['before' => (new \DateTimeImmutable("-$days days"))->format('Y-m-d H:i:s')],
        );
        $output->writeln(sprintf('%d message(s) de plus de %d jours vidé(s) de leur texte.', $n, $days));

        return Command::SUCCESS;
    }
}
