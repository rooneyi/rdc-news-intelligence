<?php

declare(strict_types=1);

namespace App\Application\Crawl;

use Doctrine\DBAL\Connection;

/**
 * File des collectes, dans la table crawl_jobs : « queued » → « running » → « completed » | « failed ».
 * L'administration y dépose une demande et rend la main tout de suite ; le worker
 * (app:crawler:worker) la prend, ainsi que les collectes planifiées.
 */
final class CrawlQueue
{
    /** Une collecte « running » depuis plus longtemps est considérée comme interrompue. */
    private const STALE_AFTER = '2 hours';

    public function __construct(private readonly Connection $db)
    {
    }

    /** @return array{id: int, status: string, limit: int, sourceId: ?string, trigger: string, queuedAt: string} */
    public function enqueue(int $limit, ?string $sourceId = null, string $trigger = 'manuel'): array
    {
        $now = new \DateTimeImmutable();
        $id = (int) $this->db->fetchOne(
            "INSERT INTO crawl_jobs (status, limit_value, saved, skipped, started_at, source_id, trigger)
             VALUES ('queued', :limit, 0, 0, :now, :source, :trigger) RETURNING id",
            ['limit' => max(1, min(10000, $limit)), 'now' => $now->format('Y-m-d H:i:s'), 'source' => $sourceId, 'trigger' => $trigger],
        );

        return [
            'id' => $id,
            'status' => 'queued',
            'limit' => max(1, min(10000, $limit)),
            'sourceId' => $sourceId,
            'trigger' => $trigger,
            'queuedAt' => $now->format(\DateTimeInterface::ATOM),
        ];
    }

    /**
     * Prend la plus ancienne demande en attente, de façon sûre même avec plusieurs workers.
     *
     * @return array{id: int, limit: int, sourceId: ?string, trigger: string}|null
     */
    public function claim(): ?array
    {
        $row = $this->db->fetchAssociative(
            "UPDATE crawl_jobs SET status = 'running', started_at = :now
             WHERE id = (SELECT id FROM crawl_jobs WHERE status = 'queued' ORDER BY id LIMIT 1 FOR UPDATE SKIP LOCKED)
             RETURNING id, limit_value, source_id, trigger",
            ['now' => self::now()],
        );
        if (false === $row) {
            return null;
        }

        return [
            'id' => (int) $row['id'],
            'limit' => (int) $row['limit_value'],
            'sourceId' => $row['source_id'] ?: null,
            'trigger' => (string) $row['trigger'],
        ];
    }

    public function finish(int $id, bool $ok, int $saved, int $skipped, ?string $note): void
    {
        $this->db->executeStatement(
            'UPDATE crawl_jobs SET status = :status, saved = :saved, skipped = :skipped, note = :note, ended_at = :now WHERE id = :id',
            ['status' => $ok ? 'completed' : 'failed', 'saved' => $saved, 'skipped' => $skipped, 'note' => $note, 'id' => $id, 'now' => self::now()],
        );
    }

    /** Collectes restées « running » après un arrêt brutal du worker. */
    public function recoverStale(): int
    {
        return (int) $this->db->executeStatement(
            "UPDATE crawl_jobs SET status = 'failed', ended_at = :now, note = 'Interrompue (worker arrêté)'
             WHERE status = 'running' AND started_at < :limit",
            ['now' => self::now(), 'limit' => (new \DateTimeImmutable('-'.self::STALE_AFTER))->format('Y-m-d H:i:s')],
        );
    }

    /** Heure de l'application (comme Doctrine), et non celle du serveur PostgreSQL. */
    private static function now(): string
    {
        return (new \DateTimeImmutable())->format('Y-m-d H:i:s');
    }

    public function pending(): int
    {
        return (int) $this->db->fetchOne("SELECT COUNT(*) FROM crawl_jobs WHERE status IN ('queued', 'running')");
    }

    public function lastScheduledAt(): ?\DateTimeImmutable
    {
        $at = $this->db->fetchOne("SELECT MAX(started_at) FROM crawl_jobs WHERE trigger = 'planifie'");

        return false === $at || null === $at ? null : new \DateTimeImmutable((string) $at);
    }
}
