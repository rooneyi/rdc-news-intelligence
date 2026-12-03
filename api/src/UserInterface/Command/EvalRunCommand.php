<?php

declare(strict_types=1);

namespace App\UserInterface\Command;

use App\Application\Evaluation\Metrics;
use App\Application\Veille\StoryMatcher;
use App\Domain\Article\ArticleRepository;
use App\Domain\Article\EmbeddingStore;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * Compare les annotations manuelles aux prédictions actuelles du système et écrit un rapport
 * Markdown, prêt pour le chapitre « Résultats » du mémoire.
 */
#[AsCommand(name: 'app:eval:run', description: 'Mesure précision, rappel et F1 sur le jeu annoté (évaluation)')]
final class EvalRunCommand extends Command
{
    public function __construct(
        private readonly ArticleRepository $articles,
        private readonly EmbeddingStore $embeddings,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addOption('dir', null, InputOption::VALUE_REQUIRED, 'Dossier des fichiers annotés', 'var/eval')
            ->addOption('report', null, InputOption::VALUE_REQUIRED, 'Rapport Markdown à écrire', 'var/eval/rapport.md');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $dir = rtrim((string) $input->getOption('dir'), '/');
        $md = ['# Évaluation — RDC News Intelligence', '', 'Généré le '.date('d/m/Y H:i').'.', ''];

        $rows = self::read("$dir/articles.csv");
        $lang = $prov = $themes = $tone = [];
        foreach ($rows as $r) {
            $article = $this->articles->find((int) $r['id']);
            if (null === $article) {
                continue;
            }
            if ('' !== trim($r['gold_lang'] ?? '')) {
                $lang[] = [trim($r['gold_lang']), (string) ($article->lang() ?? 'inconnue')];
            }
            if ('' !== trim($r['gold_provinces'] ?? '')) {
                $prov[] = [self::codes($r['gold_provinces']), $article->provinces()];
            }
            if ('' !== trim($r['gold_themes'] ?? '')) {
                $themes[] = [self::codes($r['gold_themes']), $article->themes()];
            }
            if ('' !== trim($r['gold_tone'] ?? '')) {
                $tone[] = [trim($r['gold_tone']), (string) ($article->tone() ?? 'neutral')];
            }
        }

        $md[] = '## Classement des articles';
        $md[] = '';
        $md[] = '| Tâche | n | Précision | Rappel | F1 | Exactitude |';
        $md[] = '|---|---:|---:|---:|---:|---:|';
        foreach (['Provinces' => $prov, 'Thèmes' => $themes] as $name => $pairs) {
            if ([] !== $pairs) {
                $m = Metrics::multiLabel($pairs);
                $md[] = sprintf('| %s (micro) | %d | %s | %s | %s | %s (exact) |', $name, $m['n'], self::pct($m['precision']), self::pct($m['recall']), self::pct($m['f1']), self::pct($m['exactMatch']));
            }
        }
        foreach (['Langue' => $lang, 'Ton' => $tone] as $name => $pairs) {
            if ([] !== $pairs) {
                $m = Metrics::singleLabel($pairs);
                $md[] = sprintf('| %s | %d | — | — | %s (macro) | %s |', $name, $m['n'], self::pct($m['macroF1']), self::pct($m['accuracy']));
            }
        }
        $md[] = '';
        foreach (['Langue' => $lang, 'Ton' => $tone] as $name => $pairs) {
            if ([] === $pairs) {
                continue;
            }
            $m = Metrics::singleLabel($pairs);
            $md[] = "### $name : détail par classe";
            $md[] = '';
            $md[] = '| Classe | Support | Précision | Rappel | F1 |';
            $md[] = '|---|---:|---:|---:|---:|';
            foreach ($m['perClass'] as $label => $c) {
                $md[] = sprintf('| %s | %d | %s | %s | %s |', $label, $c['support'], self::pct($c['precision']), self::pct($c['recall']), self::pct($c['f1']));
            }
            $md[] = '';
        }

        // Même fait : titres seuls, sens seul, combinaison, et balayage du seuil de sens.
        $pairs = is_file("$dir/paires.csv") ? self::read("$dir/paires.csv") : [];
        $byTitle = $bySense = $combined = $sweep = [];
        foreach ($pairs as $p) {
            $gold = trim($p['gold_same_fact'] ?? '');
            if ('' === $gold) {
                continue;
            }
            $a = $this->articles->find((int) $p['a_id']);
            $b = $this->articles->find((int) $p['b_id']);
            if (null === $a || null === $b) {
                continue;
            }
            $g = '1' === $gold;
            $title = StoryMatcher::titleScore($a, $b);
            $sim = $this->embeddings->similarity((int) $a->id(), (int) $b->id());
            $byTitle[] = [$g, $title >= StoryMatcher::STORY_THRESHOLD];
            $combined[] = [$g, StoryMatcher::sameFact($title, $sim)];
            if (null !== $sim) {
                $bySense[] = [$g, $sim >= StoryMatcher::SEMANTIC_THRESHOLD];
                foreach ([0.65, 0.70, 0.75, 0.80, 0.85, 0.90] as $t) {
                    $sweep[(string) $t][] = [$g, $sim >= $t];
                }
            }
        }
        if ([] !== $byTitle) {
            $md[] = '## Regroupement « même fait »';
            $md[] = '';
            $md[] = '| Méthode | n | Précision | Rappel | F1 |';
            $md[] = '|---|---:|---:|---:|---:|';
            foreach (['Mots du titre (Jaccard)' => $byTitle, 'Sens (embeddings)' => $bySense, 'Combinaison (système)' => $combined] as $name => $set) {
                if ([] !== $set) {
                    $m = Metrics::binary($set);
                    $md[] = sprintf('| %s | %d | %s | %s | %s |', $name, $m['n'], self::pct($m['precision']), self::pct($m['recall']), self::pct($m['f1']));
                }
            }
            if ([] !== $sweep) {
                $md[] = '';
                $md[] = '### Choix du seuil de similarité';
                $md[] = '';
                $md[] = '| Seuil | Précision | Rappel | F1 |';
                $md[] = '|---:|---:|---:|---:|';
                foreach ($sweep as $t => $set) {
                    $m = Metrics::binary($set);
                    $md[] = sprintf('| %s | %s | %s | %s |', $t, self::pct($m['precision']), self::pct($m['recall']), self::pct($m['f1']));
                }
            }
            $md[] = '';
        }

        if (count($md) <= 4 + 4) {
            $io->warning('Aucune annotation trouvée : remplissez les colonnes gold_* des fichiers exportés par app:eval:export.');

            return Command::FAILURE;
        }
        $report = (string) $input->getOption('report');
        @mkdir(dirname($report), 0775, true);
        file_put_contents($report, implode("\n", $md)."\n");
        $output->writeln(implode("\n", $md));
        $io->success("Rapport écrit dans $report");

        return Command::SUCCESS;
    }

    /** @return list<array<string, string>> */
    public static function read(string $path, string $delimiter = ','): array
    {
        if (!is_file($path)) {
            return [];
        }
        $file = fopen($path, 'r');
        $head = fgetcsv($file, null, $delimiter, '"', '') ?: [];
        $rows = [];
        while (false !== ($line = fgetcsv($file, null, $delimiter, '"', ''))) {
            if (count($line) === count($head)) {
                $rows[] = array_combine($head, array_map('strval', $line));
            }
        }
        fclose($file);

        return $rows;
    }

    /** @return list<string> codes séparés par « ; » ou « , » ; « - » = aucun */
    private static function codes(string $value): array
    {
        $value = trim($value);
        if ('-' === $value) {
            return [];
        }

        return array_values(array_filter(array_map('trim', preg_split('/[;,]/', $value) ?: [])));
    }

    private static function pct(float $x): string
    {
        return number_format($x * 100, 1, ',', ' ').' %';
    }
}
