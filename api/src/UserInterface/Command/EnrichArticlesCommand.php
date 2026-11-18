<?php

declare(strict_types=1);

namespace App\UserInterface\Command;

use App\Domain\Article\ArticleRepository;
use App\Domain\Port\MlClientInterface;
use App\Domain\Veille\VeilleReadModel;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

#[AsCommand(
    name: 'app:articles:enrich',
    description: 'Calcule langue, provinces et thèmes des articles pas encore enrichis (reprise de l’existant)',
)]
final class EnrichArticlesCommand extends Command
{
    public function __construct(
        private readonly VeilleReadModel $read,
        private readonly ArticleRepository $articles,
        private readonly MlClientInterface $ml,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addOption('limit', null, InputOption::VALUE_REQUIRED, 'Articles par lot', '200')
            ->addOption('reindex', null, InputOption::VALUE_NONE, 'Réindexer aussi dans le magasin vectoriel (métadonnées province/thème)');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $limit = max(1, (int) $input->getOption('limit'));
        $reindex = (bool) $input->getOption('reindex');
        $done = 0;
        $failed = 0;
        foreach ($this->read->unenriched($limit) as $article) {
            $context = $reindex
                ? (($this->ml->indexArticle($article)['context'] ?? null) ?: [])
                : $this->ml->enrich($article->title(), $article->content());
            if ([] === $context) {
                ++$failed;
                continue;
            }
            $article->applyContext($context);
            $this->articles->updateContext($article);
            ++$done;
        }
        $output->writeln(sprintf('%d article(s) enrichi(s), %d échec(s). Relancez tant qu’il en reste.', $done, $failed));

        return 0 === $failed ? Command::SUCCESS : Command::FAILURE;
    }
}
