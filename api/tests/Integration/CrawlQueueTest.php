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

    public function testWorkerSchedulesACrawlWhenDue(): void
    {
        $queue = self::getContainer()->get(CrawlQueue::class);
        self::assertNull($queue->lastScheduledAt());
        // Une collecte déjà en cours : le worker programme, mais ne lance rien de plus.
        $queue->enqueue(5);
        $queue->claim();

        $tester = new CommandTester((new Application(self::$kernel))->find('app:crawler:worker'));
        $tester->execute(['--once' => true, '--interval' => '30', '--enrich-batch' => '0']);

        self::assertStringContainsString('Worker démarré', $tester->getDisplay());
        self::assertNull($queue->lastScheduledAt(), 'pas de collecte planifiée tant qu’une autre est en cours');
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
