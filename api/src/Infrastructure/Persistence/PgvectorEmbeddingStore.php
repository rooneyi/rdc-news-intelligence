<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence;

use App\Domain\Article\EmbeddingStore;
use Doctrine\DBAL\Connection;

/**
 * Embeddings dans PostgreSQL (extension pgvector), table article_embeddings.
 * Index HNSW sur la distance cosinus : recherche approximative rapide, même sur des centaines
 * de milliers d'articles. Une seule base de vérité pour les articles et leurs vecteurs.
 */
final class PgvectorEmbeddingStore implements EmbeddingStore
{
    public function __construct(private readonly Connection $db)
    {
    }

    public function save(int $articleId, array $vector, string $model): void
    {
        if ([] === $vector) {
            return;
        }
        $this->db->executeStatement(
            'INSERT INTO article_embeddings (article_id, model, embedding, created_at)
             VALUES (:id, :model, CAST(:v AS vector), NOW())
             ON CONFLICT (article_id) DO UPDATE SET model = EXCLUDED.model, embedding = EXCLUDED.embedding, created_at = NOW()',
            ['id' => $articleId, 'model' => mb_substr($model, 0, 120), 'v' => self::literal($vector)],
        );
    }

    public function has(int $articleId): bool
    {
        return false !== $this->db->fetchOne('SELECT 1 FROM article_embeddings WHERE article_id = :id', ['id' => $articleId]);
    }

    public function similarTo(int $articleId, \DateTimeImmutable $from, \DateTimeImmutable $to, float $minSimilarity, int $limit = 30): array
    {
        $rows = $this->db->fetchAllKeyValue(
            'SELECT a.id, 1 - (e.embedding <=> ref.embedding) AS sim
             FROM article_embeddings ref
             JOIN article_embeddings e ON e.article_id <> ref.article_id
             JOIN articles a ON a.id = e.article_id
             WHERE ref.article_id = :id
               AND COALESCE(a.published_ts, a.created_at) BETWEEN :from AND :to
               AND 1 - (e.embedding <=> ref.embedding) >= :min
             ORDER BY e.embedding <=> ref.embedding
             LIMIT '.max(1, min(200, $limit)),
            ['id' => $articleId, 'from' => $from->format('Y-m-d H:i:s'), 'to' => $to->format('Y-m-d H:i:s'), 'min' => $minSimilarity],
        );

        return array_map('floatval', $rows);
    }

    public function nearest(array $vector, array $where, array $params, float $minSimilarity, int $limit = 200): array
    {
        if ([] === $vector) {
            return [];
        }
        $conditions = array_merge($where, ['1 - (e.embedding <=> CAST(:qv AS vector)) >= :qmin']);
        $rows = $this->db->fetchAllKeyValue(
            'SELECT a.id, 1 - (e.embedding <=> CAST(:qv AS vector)) AS sim
             FROM articles a JOIN article_embeddings e ON e.article_id = a.id
             WHERE '.implode(' AND ', $conditions).'
             ORDER BY e.embedding <=> CAST(:qv AS vector)
             LIMIT '.max(1, min(500, $limit)),
            $params + ['qv' => self::literal($vector), 'qmin' => $minSimilarity],
        );

        return array_map('floatval', $rows);
    }

    public function similarity(int $a, int $b): ?float
    {
        $sim = $this->db->fetchOne(
            'SELECT 1 - (x.embedding <=> y.embedding) FROM article_embeddings x, article_embeddings y WHERE x.article_id = :a AND y.article_id = :b',
            ['a' => $a, 'b' => $b],
        );

        return false === $sim || null === $sim ? null : (float) $sim;
    }

    public function missing(int $limit): array
    {
        return array_map('intval', $this->db->fetchFirstColumn(
            'SELECT a.id FROM articles a LEFT JOIN article_embeddings e ON e.article_id = a.id
             WHERE e.article_id IS NULL ORDER BY a.id DESC LIMIT '.max(1, $limit),
        ));
    }

    public function count(): int
    {
        return (int) $this->db->fetchOne('SELECT COUNT(*) FROM article_embeddings');
    }

    /** @param list<float> $vector */
    private static function literal(array $vector): string
    {
        return '['.implode(',', array_map(static fn ($x) => (string) (float) $x, $vector)).']';
    }
}
