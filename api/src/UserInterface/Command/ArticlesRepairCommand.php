<?php

declare(strict_types=1);

namespace App\UserInterface\Command;

use App\Crawler\ArticleBody;
use App\Crawler\ArticleQuality;
use App\Crawler\HtmlArticleExtractor;
use Doctrine\DBAL\Connection;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * Répare les articles collectés avant l'extracteur actuel :
 *  - titres : retire rubrique et nom du site (« Actualité | … | mediacongo.net ») ;
 *  - corps : relit la page des articles dont le texte est du décor (bandeau, copyright, cookies),
 *    est partagé mot pour mot avec d'autres articles du même média, ou ne parle pas du sujet du titre.
 * Le vecteur d'un article corrigé est supprimé : le worker le recalcule.
 * Sans --apply : aperçu.
 */
#[AsCommand(name: 'app:articles:repair', description: 'Corrige titres et corps mal extraits (aperçu sans --apply)')]
final class ArticlesRepairCommand extends Command
{
    public function __construct(
        private readonly Connection $db,
        private readonly HtmlArticleExtractor $extractor,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addOption('apply', null, InputOption::VALUE_NONE, 'Écrire les corrections')
            ->addOption('limit', null, InputOption::VALUE_REQUIRED, 'Pages à relire au plus', '5000')
            ->addOption('source', null, InputOption::VALUE_REQUIRED, 'Un seul média');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $apply = (bool) $input->getOption('apply');
        $limit = max(1, (int) $input->getOption('limit'));
        $source = $input->getOption('source');

        $where = null !== $source ? 'WHERE source_id = :s' : '';
        $rows = $this->db->fetchAllAssociative("SELECT id, source_id, title, content, link FROM articles $where ORDER BY id", null !== $source ? ['s' => $source] : []);

        // Débuts de texte partagés par plusieurs articles d'un même média : décor, pas article.
        $prefixCount = [];
        foreach ($rows as $r) {
            $k = $r['source_id'].'|'.mb_substr((string) $r['content'], 0, 300);
            $prefixCount[$k] = ($prefixCount[$k] ?? 0) + 1;
        }

        $titles = 0;
        $suspects = [];
        foreach ($rows as $r) {
            $clean = ArticleBody::cleanTitle((string) $r['title'], (string) $r['link']);
            if ($clean !== $r['title']) {
                ++$titles;
                if ($apply) {
                    $this->db->executeStatement('UPDATE articles SET title = :t WHERE id = :id', ['t' => $clean, 'id' => $r['id']]);
                }
                $r['title'] = $clean;
            }
            $content = (string) $r['content'];
            $shared = ($prefixCount[$r['source_id'].'|'.mb_substr($content, 0, 300)] ?? 0) > 1;
            $fit = ArticleBody::titleOverlap((string) $r['title'], mb_substr($content, 0, 3000));
            if (null !== $r['link'] && ($shared || ArticleBody::startsWithBoilerplate($content) || (null !== $fit && $fit < 0.15))) {
                $suspects[] = $r;
            }
        }
        $io->writeln(sprintf('%d titre(s) à nettoyer, %d corps suspect(s) sur %d articles.', $titles, count($suspects), count($rows)));
        if (!$apply) {
            $io->note('Aperçu seulement : relancer avec --apply pour corriger.');

            return Command::SUCCESS;
        }

        $fixed = 0;
        $removed = 0;
        $failed = 0;
        foreach (array_slice($suspects, 0, $limit) as $i => $r) {
            $page = $this->extractor->extractArticle((string) $r['link']);
            $content = null === $page ? '' : ArticleBody::cleanText($page['content']);
            $fit = ArticleBody::titleOverlap((string) $r['title'], mb_substr($content, 0, 3000));
            if (null !== $page && null === ArticleQuality::reject((string) $r['title'], $content, (string) $r['link']) && (null === $fit || $fit >= 0.15)) {
                $this->db->executeStatement('UPDATE articles SET content = :c WHERE id = :id', ['c' => $content, 'id' => $r['id']]);
                $this->db->executeStatement('DELETE FROM article_embeddings WHERE article_id = :id', ['id' => $r['id']]);
                ++$fixed;
            } elseif (null !== $page) {
                // Page relue mais toujours pas un article (vidéo, podcast, page vide) : retirée.
                $this->db->executeStatement('DELETE FROM articles WHERE id = :id', ['id' => $r['id']]);
                ++$removed;
            } else {
                ++$failed;
            }
            if (0 === ($i + 1) % 100) {
                $io->writeln(sprintf('… %d/%d (corrigés %d, retirés %d, injoignables %d)', $i + 1, min($limit, count($suspects)), $fixed, $removed, $failed));
            }
            usleep(150_000);
        }
        $io->success(sprintf('%d titre(s) nettoyé(s), %d corps corrigé(s), %d non-article(s) retiré(s), %d page(s) injoignable(s).', $titles, $fixed, $removed, $failed));

        return Command::SUCCESS;
    }
}
