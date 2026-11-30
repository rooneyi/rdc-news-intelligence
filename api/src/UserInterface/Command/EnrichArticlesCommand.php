<?php

declare(strict_types=1);

namespace App\UserInterface\Command;

use App\Application\Enrichment\ArticleEnricher;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

#[AsCommand(
    name: 'app:articles:enrich',
    description: 'Envoie au service ML les articles pas encore traités : contexte RDC (langue, provinces, thèmes, ton) et vecteur de sens',
)]
final class EnrichArticlesCommand extends Command
{
    public function __construct(private readonly ArticleEnricher $enricher)
    {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addOption('limit', null, InputOption::VALUE_REQUIRED, 'Articles par lot', '200')
            ->addOption('embeddings', null, InputOption::VALUE_NONE, 'Traiter aussi les articles déjà enrichis mais sans vecteur');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $r = $this->enricher->run(max(1, (int) $input->getOption('limit')), (bool) $input->getOption('embeddings'));
        $output->writeln(sprintf(
            '%d article(s) enrichi(s), %d vecteur(s) enregistré(s), %d échec(s). Relancez tant qu’il en reste.',
            $r['done'],
            $r['vectors'],
            $r['failed'],
        ));

        return 0 === $r['failed'] ? Command::SUCCESS : Command::FAILURE;
    }
}
