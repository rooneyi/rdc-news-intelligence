<?php

declare(strict_types=1);

namespace App\Tests\Integration;

use App\Application\Crawl\CrawlQueue;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Component\Console\Tester\CommandTester;

final class CrawlQueueTest extends DatabaseTestCase
{
    public function testQueueLifecycle(): void
    {
        $queue = self::getContainer()->get(CrawlQueue::class);

        $job = $queue->enqueue(30, 'radiookapi');
        self::assertSame(1, $queue->pending());

        $claimed = $queue->claim();
        self::assertSame($job['id'], $claimed['id']);
        self::assertSame('radiookapi', $claimed['sourceId']);
        self::assertNull($queue->claim(), 'une demande n’est prise qu’une fois');

        $queue->finish($claimed['id'], true, 12, 3, null);
        self::assertSame(0, $queue->pending());
        self::assertSame('completed', $this->db->fetchOne('SELECT status FROM crawl_jobs WHERE id = :id', ['id' => $job['id']]));
    }

    public function testStaleRunningJobsAreRecovered(): void
    {
        $queue = self::getContainer()->get(CrawlQueue::class);
        $queue->enqueue(10);
        $queue->claim();
        $this->db->executeStatement('UPDATE crawl_jobs SET started_at = :t', ['t' => (new \DateTimeImmutable('-3 hours'))->format('Y-m-d H:i:s')]);

        self::assertSame(1, $queue->recoverStale());
        self::assertSame(0, $queue->pending());
    }

    public function testInterruptedJobsAreRecoveredWhenTheWorkerStarts(): void
    {
        $queue = self::getContainer()->get(CrawlQueue::class);
        $manual = $queue->enqueue(10);
        $queue->claim();
        $history = $queue->enqueue(5000, null, 'historique');
        $queue->claim();

        self::assertSame(['requeued' => 1, 'failed' => 1], $queue->recoverInterrupted());
        self::assertSame('failed', $this->db->fetchOne('SELECT status FROM crawl_jobs WHERE id = :id', ['id' => $manual['id']]));
        self::assertSame('queued', $this->db->fetchOne('SELECT status FROM crawl_jobs WHERE id = :id', ['id' => $history['id']]), 'l’historique reprend');
    }

    public function testQueuedWorkRunsBeforeAScheduledCrawl(): void
    {
        $queue = self::getContainer()->get(CrawlQueue::class);
        self::assertNull($queue->lastScheduledAt());
        // Demande en attente sur un média inconnu : traitée sans réseau, et pas de collecte planifiée en plus.
        $job = $queue->enqueue(5, 'media_inexistant');

        $tester = new CommandTester((new Application(self::$kernel))->find('app:crawler:worker'));
        $tester->execute(['--once' => true, '--interval' => '30', '--enrich-batch' => '0']);

        self::assertStringContainsString('Worker démarré', $tester->getDisplay());
        self::assertSame('completed', $this->db->fetchOne('SELECT status FROM crawl_jobs WHERE id = :id', ['id' => $job['id']]));
        self::assertNull($queue->lastScheduledAt(), 'pas de collecte planifiée tant qu’une autre attend');
    }

    public function testProgressAndOutOfQueueRecord(): void
    {
        $queue = self::getContainer()->get(CrawlQueue::class);
        $job = $queue->enqueue(5000, null, 'historique');
        $queue->progress($job['id'], 120, 30);
        self::assertSame(120, (int) $this->db->fetchOne('SELECT saved FROM crawl_jobs WHERE id = :id', ['id' => $job['id']]));

        $queue->record('planifie', 50, 7, 3, 'Pendant la collecte historique', new \DateTimeImmutable('-1 minute'));
        self::assertNotNull($queue->lastScheduledAt());
    }

    public function testBackfillTargetDoesNotLoopOnEmptyHarvests(): void
    {
        $queue = self::getContainer()->get(CrawlQueue::class);
        // Dernière collecte historique terminée à l'instant sans rien trouver : on attend.
        $job = $queue->enqueue(3000, null, 'historique');
        $queue->claim();
        $queue->finish($job['id'], true, 0, 120, null);

        $tester = new CommandTester((new Application(self::$kernel))->find('app:crawler:worker'));
        $tester->execute(['--once' => true, '--interval' => '0', '--enrich-batch' => '0', '--backfill-target' => '50000']);

        self::assertSame(0, $queue->pending());
        self::assertStringNotContainsString('Objectif', $tester->getDisplay());
        self::assertSame(0, $queue->lastFinished('historique')['saved']);
    }

    public function testStatusExposesQueueAndVectors(): void
    {
        self::getContainer()->get(CrawlQueue::class)->enqueue(20);

        $data = json_decode((string) $this->request('GET', '/api/v1/admin/crawler', $this->adminHeaders())->getContent(), true);

        self::assertSame(1, $data['pending']);
        self::assertSame(0, $data['vectors']);
        self::assertSame('queued', $data['latest']['status']);
    }
}
