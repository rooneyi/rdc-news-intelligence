<?php

declare(strict_types=1);

namespace App\UserInterface\Command;

use App\Application\Veille\StoryMatcher;
use App\Domain\Article\ArticleRepository;
use App\Domain\Article\EmbeddingStore;
use Doctrine\DBAL\Connection;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * Prépare le jeu d'évaluation à annoter à la main (protocole : docs/EVALUATION.md).
 * - articles.csv : échantillon stratifié par source, colonnes « gold_* » vides à remplir ;
 * - paires.csv   : paires d'articles proches dans le temps, à étiqueter « même fait » (1) ou non (0).
 * Les prédictions du système ne sont PAS exportées, pour ne pas influencer l'annotateur.
 */
#[AsCommand(name: 'app:eval:export', description: 'Exporte un échantillon d’articles et de paires à annoter (évaluation)')]
final class EvalExportCommand extends Command
{
    public function __construct(
        private readonly Connection $db,
        private readonly ArticleRepository $articles,
        private readonly EmbeddingStore $embeddings,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addOption('size', null, InputOption::VALUE_REQUIRED, 'Nombre d’articles', '300')
            ->addOption('pairs', null, InputOption::VALUE_REQUIRED, 'Nombre de paires', '200')
            ->addOption('dir', null, InputOption::VALUE_REQUIRED, 'Dossier de sortie', 'var/eval')
            ->addOption('seed', null, InputOption::VALUE_REQUIRED, 'Graine du tirage (reproductible)', '2026');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $dir = rtrim((string) $input->getOption('dir'), '/');
        if (!is_dir($dir) && !mkdir($dir, 0775, true)) {
            $io->error("Impossible de créer $dir");

            return Command::FAILURE;
        }
        $seed = (float) ((int) $input->getOption('seed') % 1000) / 1000;
        $this->db->executeQuery('SELECT setseed(:s)', ['s' => $seed]);

        // Échantillon stratifié : le même nombre d'articles par source (au plus), au hasard.
        $size = max(1, (int) $input->getOption('size'));
        $sources = max(1, (int) $this->db->fetchOne('SELECT COUNT(DISTINCT source_id) FROM articles'));
        $perSource = max(1, (int) ceil($size / $sources));
        $rows = $this->db->fetchAllAssociative(
            'SELECT id, source_id, title, left(content, 600) AS excerpt, link FROM (
                SELECT a.*, row_number() OVER (PARTITION BY source_id ORDER BY random()) AS r FROM articles a
             ) t WHERE r <= :per ORDER BY random() LIMIT :size',
            ['per' => $perSource, 'size' => $size],
        );
        $file = fopen("$dir/articles.csv", 'w');
        fputcsv($file, ['id', 'source', 'title', 'excerpt', 'link', 'gold_lang', 'gold_provinces', 'gold_themes', 'gold_tone'], ',', '"', '');
        foreach ($rows as $r) {
            fputcsv($file, [$r['id'], $r['source_id'], $r['title'], preg_replace('/\s+/u', ' ', (string) $r['excerpt']), $r['link'], '', '', '', ''], ',', '"', '');
        }
        fclose($file);

        // Paires : moitié « proches » (même fait probable), moitié prises au hasard dans la même semaine.
        $pairs = max(0, (int) $input->getOption('pairs'));
        $candidates = $this->db->fetchAllAssociative(
            'SELECT a.id AS a, b.id AS b FROM articles a JOIN articles b
               ON b.id > a.id AND abs(extract(epoch FROM COALESCE(a.published_ts, a.created_at) - COALESCE(b.published_ts, b.created_at))) < 7 * 86400
               AND a.source_id IS DISTINCT FROM b.source_id
             ORDER BY random() LIMIT 20000',
        );
        $scored = [];
        foreach ($candidates as $c) {
            $x = $this->articles->find((int) $c['a']);
            $y = $this->articles->find((int) $c['b']);
            if (null === $x || null === $y) {
                continue;
            }
            $sim = $this->embeddings->similarity((int) $c['a'], (int) $c['b']);
            $scored[] = ['a' => $x, 'b' => $y, 'score' => max(StoryMatcher::titleScore($x, $y), $sim ?? 0.0)];
        }
        usort($scored, static fn ($p, $q) => $q['score'] <=> $p['score']);
        $close = array_slice($scored, 0, intdiv($pairs, 2));
        $rest = array_slice($scored, intdiv($pairs, 2));
        shuffle($rest);
        $selection = array_merge($close, array_slice($rest, 0, $pairs - count($close)));
        shuffle($selection);

        $file = fopen("$dir/paires.csv", 'w');
        fputcsv($file, ['a_id', 'b_id', 'a_title', 'b_title', 'a_source', 'b_source', 'gold_same_fact'], ',', '"', '');
        foreach ($selection as $p) {
            fputcsv($file, [$p['a']->id(), $p['b']->id(), $p['a']->title(), $p['b']->title(), $p['a']->sourceId(), $p['b']->sourceId(), ''], ',', '"', '');
        }
        fclose($file);

        $io->success(sprintf(
            '%d articles → %s/articles.csv, %d paires → %s/paires.csv. Remplissez les colonnes gold_*, puis lancez app:eval:run.',
            count($rows),
            $dir,
            count($selection),
            $dir,
        ));

        return Command::SUCCESS;
    }
}
