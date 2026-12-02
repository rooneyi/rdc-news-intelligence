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

    /**
     * Au démarrage du worker (un seul worker) : toute collecte « running » a été interrompue.
     * Une collecte historique est remise en file (elle reprend en sautant les articles déjà connus),
     * les autres sont marquées en échec.
     *
     * @return array{requeued: int, failed: int}
     */
    public function recoverInterrupted(): array
    {
        $requeued = (int) $this->db->executeStatement(
            "UPDATE crawl_jobs SET status = 'queued', note = 'Reprise après redémarrage du worker' WHERE status = 'running' AND trigger = 'historique'",
        );
        $failed = (int) $this->db->executeStatement(
            "UPDATE crawl_jobs SET status = 'failed', ended_at = :now, note = 'Interrompue (worker arrêté)' WHERE status = 'running'",
            ['now' => self::now()],
        );

        return ['requeued' => $requeued, 'failed' => $failed];
    }

    /** Remet une collecte en file (arrêt demandé en cours de route). */
    public function requeue(int $id, int $saved, int $skipped): void
    {
        $this->db->executeStatement(
            "UPDATE crawl_jobs SET status = 'queued', saved = :saved, skipped = :skipped, note = 'Reprise après redémarrage du worker' WHERE id = :id",
            ['id' => $id, 'saved' => $saved, 'skipped' => $skipped],
        );
    }

    /** Avancement d'une longue collecte, visible dans l'administration. */
    public function progress(int $id, int $saved, int $skipped): void
    {
        $this->db->executeStatement('UPDATE crawl_jobs SET saved = :saved, skipped = :skipped WHERE id = :id', ['id' => $id, 'saved' => $saved, 'skipped' => $skipped]);
    }

    /** Collecte exécutée hors file (planifiée pendant une collecte historique), enregistrée comme terminée. */
    public function record(string $trigger, int $limit, int $saved, int $skipped, ?string $note, \DateTimeImmutable $startedAt): void
    {
        $this->db->executeStatement(
            "INSERT INTO crawl_jobs (status, limit_value, saved, skipped, started_at, ended_at, source_id, trigger, note)
             VALUES ('completed', :limit, :saved, :skipped, :started, :now, NULL, :trigger, :note)",
            ['limit' => $limit, 'saved' => $saved, 'skipped' => $skipped, 'started' => $startedAt->format('Y-m-d H:i:s'), 'now' => self::now(), 'trigger' => $trigger, 'note' => $note],
        );
    }

    /**
     * Dernière collecte terminée d'un type donné.
     *
     * @return array{saved: int, endedAt: \DateTimeImmutable}|null
     */
    public function lastFinished(string $trigger): ?array
    {
        $row = $this->db->fetchAssociative(
            "SELECT saved, ended_at FROM crawl_jobs WHERE trigger = :t AND status IN ('completed', 'failed') AND ended_at IS NOT NULL ORDER BY ended_at DESC LIMIT 1",
            ['t' => $trigger],
        );

        return false === $row ? null : ['saved' => (int) $row['saved'], 'endedAt' => new \DateTimeImmutable((string) $row['ended_at'])];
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
