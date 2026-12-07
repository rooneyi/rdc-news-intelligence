<?php

declare(strict_types=1);

namespace App\UserInterface\Command;

use App\Application\Messaging\CoverageReport;
use App\Application\Messaging\Verdict;
use App\Application\Veille\StoryMatcher;
use App\Domain\Article\ArticleRepository;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * Évalue la réponse du bot sur un jeu de messages annotés (claim;kind;article_id;note).
 *
 * - pos : le bot doit confirmer (🟢 🔵 🟡) en citant l'article attendu ou un article du même fait ;
 * - neg_* : le bot ne doit pas confirmer (⚪ ou 🟠 attendus).
 *
 * Précision = confirmations justes / confirmations ; rappel = positifs confirmés avec le bon fait / positifs.
 */
#[AsCommand(name: 'app:eval:claims', description: 'Mesure la justesse des réponses du bot sur un jeu de rumeurs annotées')]
final class EvalClaimsCommand extends Command
{
    public function __construct(
        private readonly CoverageReport $coverage,
        private readonly ArticleRepository $articles,
        private readonly StoryMatcher $stories,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addOption('file', null, InputOption::VALUE_REQUIRED, 'Jeu annoté', 'eval/claims.csv')
            ->addOption('report', null, InputOption::VALUE_REQUIRED, 'Rapport Markdown', 'var/eval/bot.md')
            ->addOption('same-fact', null, InputOption::VALUE_REQUIRED, 'Seuil « même fait » à essayer (sinon celui du code)')
            ->addOption('errors', null, InputOption::VALUE_REQUIRED, 'Erreurs à relire (CSV)', 'var/eval/bot-erreurs.csv');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $rows = EvalRunCommand::read((string) $input->getOption('file'), ';');
        if ([] === $rows) {
            $io->error('Jeu vide ou introuvable.');

            return Command::FAILURE;
        }
        if (null !== $input->getOption('same-fact')) {
            CoverageReport::$sameFact = (float) $input->getOption('same-fact');
        }
        $by = [];
        $verdicts = [];
        $names = $this->coverage->sourceNames();
        $errors = [['claim', 'kind', 'attendu', 'réponse', 'articles cités']];
        $tp = $fp = $pos = 0;
        $times = [];
        foreach ($rows as $r) {
            $kind = trim((string) ($r['kind'] ?? ''));
            $claim = trim((string) ($r['claim'] ?? ''));
            if ('' === $claim || '' === $kind) {
                continue;
            }
            $t0 = microtime(true);
            $report = $this->coverage->forClaim($claim);
            $times[] = (microtime(true) - $t0) * 1000;
            if (!$report['searched']) {
                $io->warning('Service ML indisponible : évaluation interrompue.');

                return Command::FAILURE;
            }
            $confirmed = [] !== $report['matches'] && true !== ($report['weak'] ?? false);
            $answer = [] === $report['matches'] ? 'aucun' : ($confirmed ? 'confirmé' : 'proche');
            $cited = array_map(static fn (array $m): int => (int) $m['article']->id(), $report['matches']);

            $right = false;
            if ('pos' === $kind) {
                ++$pos;
                $expected = $this->sameFact((int) ($r['article_id'] ?? 0));
                $right = $confirmed && [] !== array_intersect($cited, $expected);
                $outcome = $right ? 'bon fait' : ($confirmed ? 'autre fait' : $answer);
                if ($right) {
                    ++$tp;
                } elseif ($confirmed) {
                    ++$fp;
                }
            } else {
                $right = !$confirmed;
                $outcome = $answer;
                if ($confirmed) {
                    ++$fp;
                }
            }
            $vk = Verdict::decide($report, $names)['key'];
            $verdicts[$kind][$vk] = ($verdicts[$kind][$vk] ?? 0) + 1;
            $by[$kind][$outcome] = ($by[$kind][$outcome] ?? 0) + 1;
            $by[$kind]['total'] = ($by[$kind]['total'] ?? 0) + 1;
            if (!$right) {
                $errors[] = [$claim, $kind, 'pos' === $kind ? 'confirmé, article '.$r['article_id'] : 'pas de confirmation', $outcome, implode(' ', $cited)];
            }
        }

        $precision = $tp + $fp > 0 ? $tp / ($tp + $fp) : 0.0;
        $recall = $pos > 0 ? $tp / $pos : 0.0;
        $f1 = $precision + $recall > 0 ? 2 * $precision * $recall / ($precision + $recall) : 0.0;
        sort($times);
        $median = $times[(int) floor(count($times) / 2)] ?? 0.0;

        $md = ['# Évaluation du bot (vérification de rumeurs)', '', 'Généré le '.date('d/m/Y H:i').', '.count($rows).' messages, seuil « même fait » '.CoverageReport::$sameFact.'.', '',
            '| Mesure | Valeur |', '|---|---|',
            sprintf('| Précision des confirmations | %.1f %% |', 100 * $precision),
            sprintf('| Rappel (faits réels confirmés avec le bon article) | %.1f %% |', 100 * $recall),
            sprintf('| F1 | %.3f |', $f1),
            sprintf('| Temps de réponse médian | %d ms |', (int) $median), '',
            '| Type | Total | Détail |', '|---|---|---|'];
        foreach ($by as $kind => $counts) {
            $total = $counts['total'];
            unset($counts['total']);
            arsort($counts);
            $md[] = sprintf('| %s | %d | %s |', $kind, $total, implode(', ', array_map(static fn ($k, $v) => "$k : $v", array_keys($counts), $counts)));
        }
        $md[] = '';
        $md[] = '## Verdict affiché';
        $md[] = '';
        $md[] = '| Type | Verdicts |';
        $md[] = '|---|---|';
        foreach ($verdicts as $kind => $counts) {
            arsort($counts);
            $md[] = sprintf('| %s | %s |', $kind, implode(', ', array_map(static fn ($k, $v) => "$k : $v", array_keys($counts), $counts)));
        }
        $md[] = '';
        $md[] = 'pos : fait réel reformulé ; neg_place : lieu changé ; neg_number : chiffre changé ; neg_invented : rumeur inventée.';

        $report = (string) $input->getOption('report');
        @mkdir(\dirname($report), 0775, true);
        file_put_contents($report, implode("\n", $md)."\n");
        $fh = fopen((string) $input->getOption('errors'), 'w');
        if (false !== $fh) {
            foreach ($errors as $e) {
                fputcsv($fh, $e, ';', '"', '');
            }
            fclose($fh);
        }
        $output->writeln(implode("\n", $md));

        return Command::SUCCESS;
    }

    /** @return list<int> l'article attendu et ceux qui rapportent le même fait */
    private function sameFact(int $id): array
    {
        $article = $this->articles->find($id);
        if (null === $article) {
            return [$id];
        }
        $ids = [$id];
        foreach ($this->stories->around($article)['story'] as $st) {
            $ids[] = (int) $st['article']->id();
        }

        return $ids;
    }
}
