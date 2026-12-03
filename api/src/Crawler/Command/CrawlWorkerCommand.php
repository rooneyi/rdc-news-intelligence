<?php

declare(strict_types=1);

namespace App\Crawler\Command;

use App\Application\Crawl\CrawlQueue;
use App\Application\Enrichment\ArticleEnricher;
use App\Application\Trust\StorySummaries;
use App\Application\Veille\VeilleNotes;
use App\Crawler\CrawlRunner;
use App\Domain\Article\ArticleRepository;
use Doctrine\Persistence\ManagerRegistry;
use Psr\Log\LoggerInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * Worker de collecte, à laisser tourner (service « crawler » de Docker) :
 * 1. exécute les collectes demandées depuis l'administration ;
 * 2. lance une collecte planifiée toutes les N minutes ;
 * 3. entre deux collectes, rattrape l'enrichissement et les vecteurs manquants (service ML).
 */
#[AsCommand(name: 'app:crawler:worker', description: 'Collecte en continu : file de l’administration, collecte planifiée, rattrapage ML')]
final class CrawlWorkerCommand extends Command
{
    private bool $stop = false;

    private int $backfillTarget = 0;
    private bool $synthesesEnabled = true;
    private int $backfillBatch = 3000;

    public function __construct(
        private readonly CrawlQueue $queue,
        private readonly CrawlRunner $runner,
        private readonly ArticleEnricher $enricher,
        private readonly ManagerRegistry $doctrine,
        private readonly ArticleRepository $articles,
        private readonly StorySummaries $summaries,
        private readonly VeilleNotes $notes,
        private readonly LoggerInterface $logger,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addOption('interval', null, InputOption::VALUE_REQUIRED, 'Minutes entre deux collectes planifiées (0 = jamais)', '30')
            ->addOption('limit', null, InputOption::VALUE_REQUIRED, 'Articles max par collecte planifiée', '50')
            ->addOption('enrich-batch', null, InputOption::VALUE_REQUIRED, 'Articles passés au ML entre deux tours (0 = jamais)', '25')
            ->addOption('sleep', null, InputOption::VALUE_REQUIRED, 'Secondes d’attente quand il n’y a rien à faire', '10')
            ->addOption('once', null, InputOption::VALUE_NONE, 'Un seul tour (tests, cron)')
            ->addOption('backfill-target', null, InputOption::VALUE_REQUIRED, 'Enchaîner les collectes historiques tant que la base compte moins d’articles (0 = non)', '0')
            ->addOption('no-syntheses', null, InputOption::VALUE_NONE, 'Ne pas rédiger de synthèses IA (faits recoupés, notes de veille)')
            ->addOption('backfill-batch', null, InputOption::VALUE_REQUIRED, 'Nouveaux articles visés par collecte historique automatique', '3000');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $interval = max(0, (int) $input->getOption('interval'));
        $limit = max(1, (int) $input->getOption('limit'));
        $batch = max(0, (int) $input->getOption('enrich-batch'));
        $sleep = max(1, (int) $input->getOption('sleep'));
        $once = (bool) $input->getOption('once');
        $this->backfillTarget = max(0, (int) $input->getOption('backfill-target'));
        $this->synthesesEnabled = !$input->getOption('no-syntheses');
        $this->backfillBatch = max(100, (int) $input->getOption('backfill-batch'));

        if (function_exists('pcntl_signal')) {
            pcntl_async_signals(true);
            $handler = function (): void {
                $this->stop = true;
            };
            pcntl_signal(SIGTERM, $handler);
            pcntl_signal(SIGINT, $handler);
        }

        $output->writeln(sprintf('Worker démarré : collecte planifiée toutes les %s, %d articles max.', $interval > 0 ? $interval.' min' : '— (désactivée)', $limit));
        $recovered = $this->queue->recoverInterrupted();
        if ($recovered['requeued'] > 0) {
            $output->writeln(sprintf('%d collecte(s) historique(s) interrompue(s) : reprise.', $recovered['requeued']));
        }
        if ($recovered['failed'] > 0) {
            $output->writeln(sprintf('%d collecte(s) interrompue(s) marquée(s) en échec.', $recovered['failed']));
        }

        do {
            $worked = $this->tick($interval, $limit, $batch, $output);
            $this->doctrine->getManager()->clear();
            if (!$this->doctrine->getManager()->isOpen()) {
                $this->doctrine->resetManager();
            }
            if (!$once && !$worked && !$this->stop) {
                sleep($sleep);
            }
        } while (!$once && !$this->stop);

        $output->writeln('Worker arrêté.');

        return Command::SUCCESS;
    }

    /** @return bool vrai si quelque chose a été fait (on enchaîne sans attendre) */
    public function tick(int $interval, int $limit, int $batch, OutputInterface $output): bool
    {
        $last = $this->queue->lastScheduledAt();
        if ($interval > 0 && (null === $last || $last < new \DateTimeImmutable("-$interval minutes")) && 0 === $this->queue->pending()) {
            $this->queue->enqueue($limit, null, 'planifie');
        }

        $this->continueBackfill($output);

        $job = $this->queue->claim();
        if (null !== $job) {
            $output->writeln(sprintf('[%s] Collecte #%d (%s%s, %d max)…', date('H:i:s'), $job['id'], $job['trigger'], $job['sourceId'] ? ', '.$job['sourceId'] : '', $job['limit']));
            try {
                $result = 'historique' === $job['trigger']
                    ? $this->runner->backfill($job['limit'], $job['sourceId'], 15, function (int $saved, int $skipped) use ($job, $interval, $limit, $output): bool {
                        // Une collecte historique dure des heures : on garde l'actualité fraîche en parallèle.
                        $this->queue->progress($job['id'], $saved, $skipped);
                        // Longue collecte : on vide la mémoire de Doctrine entre deux médias.
                        $this->doctrine->getManager()->clear();
                        $this->scheduledDuringBackfill($interval, $limit, $output);
                        // Synthèses IA (au plus une note ou deux faits par média traité ; pause si le modèle est éteint).
                        $this->writeSyntheses($output);

                        return !$this->stop;
                    })
                    : $this->runner->run($job['limit'], $job['sourceId']);
                if (true === ($result['interrupted'] ?? false)) {
                    $this->queue->requeue($job['id'], (int) $result['saved'], (int) $result['skipped']);
                    $output->writeln(sprintf('[%s] Collecte #%d mise en pause : %d nouveaux, reprise au prochain démarrage.', date('H:i:s'), $job['id'], $result['saved']));

                    return true;
                }
                $this->queue->finish($job['id'], true, (int) $result['saved'], (int) $result['skipped'], $result['note'] ?? null);
                $output->writeln(sprintf('[%s] Collecte #%d terminée : %d nouveaux, %d déjà connus.', date('H:i:s'), $job['id'], $result['saved'], $result['skipped']));
            } catch (\Throwable $e) {
                $this->queue->finish($job['id'], false, 0, 0, mb_substr($e->getMessage(), 0, 500));
                $this->logger->error('[Worker] collecte en échec', ['job' => $job['id'], 'error' => $e->getMessage()]);
                $output->writeln(sprintf('<error>Collecte #%d en échec : %s</error>', $job['id'], $e->getMessage()));
            }

            return true;
        }

        if ($batch > 0) {
            $r = $this->enricher->run($batch);
            if ($r['done'] > 0 || $r['vectors'] > 0) {
                $output->writeln(sprintf('[%s] Rattrapage ML : %d enrichi(s), %d vecteur(s).', date('H:i:s'), $r['done'], $r['vectors']));

                return 0 === $r['failed'];
            }
        }

        return $this->writeSyntheses($output);
    }

    /** Synthèses IA (faits recoupés, notes de veille) quand il n'y a rien d'autre à faire. */
    private function writeSyntheses(OutputInterface $output): bool
    {
        if (!$this->synthesesEnabled) {
            return false;
        }
        try {
            $n = $this->notes->refreshDue(1);
            if ($n['written'] > 0 || $n['sent'] > 0) {
                $output->writeln(sprintf('[%s] Notes de veille : %d rédigée(s), %d envoyée(s).', date('H:i:s'), $n['written'], $n['sent']));

                return true;
            }
            $s = $this->summaries->refreshRecent(2);
            if ($s['done'] > 0) {
                $output->writeln(sprintf('[%s] Synthèses « ce que disent les médias » : %d rédigée(s).', date('H:i:s'), $s['done']));

                return true;
            }
        } catch (\Throwable $e) {
            $this->logger->warning('[Worker] synthèses IA en échec', ['error' => $e->getMessage()]);
        }

        return false;
    }

    /** Collecte planifiée exécutée entre deux médias d'une collecte historique, si elle est due. */
    private function scheduledDuringBackfill(int $interval, int $limit, OutputInterface $output): void
    {
        $last = $this->queue->lastScheduledAt();
        if ($interval <= 0 || (null !== $last && $last >= new \DateTimeImmutable("-$interval minutes"))) {
            return;
        }
        $started = new \DateTimeImmutable();
        try {
            $r = $this->runner->run($limit);
            $this->queue->record('planifie', $limit, (int) $r['saved'], (int) $r['skipped'], 'Pendant la collecte historique', $started);
            $output->writeln(sprintf('[%s] Collecte planifiée (pendant l’historique) : %d nouveaux.', date('H:i:s'), $r['saved']));
        } catch (\Throwable $e) {
            $this->queue->record('planifie', $limit, 0, 0, mb_substr('Échec : '.$e->getMessage(), 0, 500), $started);
        }
    }

    /**
     * Objectif de volume (--backfill-target) : dès que la file est vide, une nouvelle collecte historique
     * repart là où la précédente s'est arrêtée. Si la dernière n'a rien trouvé, on attend 3 h.
     */
    private function continueBackfill(OutputInterface $output): void
    {
        if ($this->backfillTarget <= 0 || $this->queue->pending() > 0) {
            return;
        }
        $count = $this->articles->countAll();
        if ($count >= $this->backfillTarget) {
            return;
        }
        $last = $this->queue->lastFinished('historique');
        if (null !== $last && 0 === $last['saved'] && $last['endedAt'] > new \DateTimeImmutable('-3 hours')) {
            return;
        }
        $job = $this->queue->enqueue($this->backfillBatch, null, 'historique');
        $output->writeln(sprintf('[%s] Objectif %d articles (%d en base) : collecte historique #%d lancée.', date('H:i:s'), $this->backfillTarget, $count, $job['id']));
    }
}
