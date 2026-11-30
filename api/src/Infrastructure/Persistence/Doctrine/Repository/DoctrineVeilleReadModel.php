<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence\Doctrine\Repository;

use App\Domain\Rdc\RdcCatalog;
use App\Domain\Veille\VeilleReadModel;
use App\Infrastructure\Persistence\Doctrine\Entity\ArticleEntity;
use App\Domain\Article\EmbeddingStore;
use Doctrine\ORM\EntityManagerInterface;

final class DoctrineVeilleReadModel implements VeilleReadModel
{
    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly DoctrineArticleRepository $articles,
        private readonly EmbeddingStore $embeddings,
    ) {
    }

    public function feed(
        array $provinces,
        array $themes,
        ?string $lang,
        ?string $q,
        ?\DateTimeImmutable $since,
        ?string $sourceId,
        int $limit,
        int $offset,
        string $sort = 'date',
        ?string $tone = null,
        ?array $queryVector = null,
    ): array {
        $where = [];
        $params = [];
        foreach (array_values($provinces) as $i => $code) {
            $params["p$i"] = '%,'.$code.',%';
        }
        if ([] !== $provinces) {
            $where[] = '('.implode(' OR ', array_map(static fn ($i) => "a.provinces LIKE :p$i", array_keys(array_values($provinces)))).')';
        }
        foreach (array_values($themes) as $i => $code) {
            $params["t$i"] = '%,'.$code.',%';
        }
        if ([] !== $themes) {
            $where[] = '('.implode(' OR ', array_map(static fn ($i) => "a.themes LIKE :t$i", array_keys(array_values($themes)))).')';
        }
        if (null !== $lang && isset(RdcCatalog::LANGS[$lang])) {
            $where[] = 'a.lang = :lang';
            $params['lang'] = $lang;
        }
        if (null !== $sourceId && '' !== $sourceId) {
            $where[] = 'a.source_id = :src';
            $params['src'] = $sourceId;
        }
        if (null !== $tone && isset(\App\Domain\Article\Article::TONES[$tone])) {
            $where[] = 'a.tone = :tone';
            $params['tone'] = $tone;
        }
        if (null !== $since) {
            $where[] = 'COALESCE(a.published_ts, a.created_at) >= :since';
            $params['since'] = $since->format('Y-m-d H:i:s');
        }

        $q = null !== $q ? trim($q) : null;
        if (null !== $q && '' !== $q && null !== $queryVector && [] !== $queryVector) {
            return $this->hybrid($q, $queryVector, $where, $params, $limit, $offset, $sort);
        }
        $rank = null;
        if (null !== $q && '' !== $q) {
            // Recherche plein texte (français, sans accents, syntaxe « web » : "expression exacte", -exclu, OR).
            $params['q'] = $q;
            $fts = array_merge($where, ["rdc_search_document(a.title, a.content) @@ websearch_to_tsquery('french', rdc_unaccent(:q))"]);
            $total = $this->count($fts, $params);
            if ($total > 0) {
                $where = $fts;
                $rank = "ts_rank_cd(rdc_search_document(a.title, a.content), websearch_to_tsquery('french', rdc_unaccent(:q)))";
            } else {
                // Repli : mot partiel ou nom propre mal découpé (ex. « Kamitu »).
                $params['like'] = '%'.mb_strtolower($q).'%';
                $where[] = "(rdc_unaccent(lower(a.title)) LIKE rdc_unaccent(:like) OR rdc_unaccent(lower(a.content)) LIKE rdc_unaccent(:like))";
                unset($params['q']);
                $total = $this->count($where, $params);
                $rank = 'CASE WHEN rdc_unaccent(lower(a.title)) LIKE rdc_unaccent(:like) THEN 1 ELSE 0 END';
            }
        } else {
            $total = $this->count($where, $params);
        }

        $order = 'pertinence' === $sort && null !== $rank
            ? "$rank DESC, COALESCE(a.published_ts, a.created_at) DESC"
            : 'COALESCE(a.published_ts, a.created_at) DESC';
        $sql = 'SELECT a.id FROM articles a'.([] !== $where ? ' WHERE '.implode(' AND ', $where) : '')
            .' ORDER BY '.$order.', a.id DESC'
            .sprintf(' LIMIT %d OFFSET %d', max(1, min(100, $limit)), max(0, $offset));
        $ids = array_map('intval', $this->em->getConnection()->fetchFirstColumn($sql, $params));

        return ['total' => $total, 'items' => $this->load($ids)];
    }

    private const RRF_K = 60;
    private const HYBRID_CANDIDATES = 200;
    private const MIN_SEMANTIC_SIMILARITY = 0.45;

    /**
     * Recherche hybride : mots-clés (plein texte) et sens (pgvector), fusionnés par
     * « reciprocal rank fusion » : score = somme des 1 / (60 + rang) dans chaque liste.
     * Un article bien classé par les deux méthodes passe devant ; un article trouvé par
     * le sens seul (synonyme, autre langue) remonte quand même.
     *
     * @param list<float>          $vector
     * @param list<string>         $where
     * @param array<string, mixed> $params
     *
     * @return array{total: int, items: list<\App\Domain\Article\Article>, mode: string}
     */
    private function hybrid(string $q, array $vector, array $where, array $params, int $limit, int $offset, string $sort): array
    {
        $db = $this->em->getConnection();
        $fts = array_merge($where, ["rdc_search_document(a.title, a.content) @@ websearch_to_tsquery('french', rdc_unaccent(:q))"]);
        $keyword = array_map('intval', $db->fetchFirstColumn(
            'SELECT a.id FROM articles a WHERE '.implode(' AND ', $fts)
            ." ORDER BY ts_rank_cd(rdc_search_document(a.title, a.content), websearch_to_tsquery('french', rdc_unaccent(:q))) DESC, a.id DESC"
            .' LIMIT '.self::HYBRID_CANDIDATES,
            $params + ['q' => $q],
        ));
        if ([] === $keyword) {
            // Mot partiel ou nom propre mal découpé (ex. « Kamitu ») : correspondance de sous-chaîne.
            $keyword = array_map('intval', $db->fetchFirstColumn(
                'SELECT a.id FROM articles a WHERE '.implode(' AND ', array_merge($where, [
                    '(rdc_unaccent(lower(a.title)) LIKE rdc_unaccent(:like) OR rdc_unaccent(lower(a.content)) LIKE rdc_unaccent(:like))',
                ]))
                .' ORDER BY CASE WHEN rdc_unaccent(lower(a.title)) LIKE rdc_unaccent(:like) THEN 0 ELSE 1 END, a.id DESC LIMIT '.self::HYBRID_CANDIDATES,
                $params + ['like' => '%'.mb_strtolower($q).'%'],
            ));
        }
        $semantic = array_keys($this->embeddings->nearest(
            $vector,
            [] !== $where ? $where : ['TRUE'],
            $params,
            self::MIN_SEMANTIC_SIMILARITY,
            self::HYBRID_CANDIDATES,
        ));

        $scores = [];
        foreach ([$keyword, $semantic] as $list) {
            foreach ($list as $rank => $id) {
                $scores[$id] = ($scores[$id] ?? 0.0) + 1.0 / (self::RRF_K + $rank + 1);
            }
        }
        if ([] === $scores) {
            return ['total' => 0, 'items' => [], 'mode' => 'hybride'];
        }
        arsort($scores);
        $ids = array_keys($scores);
        if ('pertinence' !== $sort) {
            $ids = array_map('intval', $db->fetchFirstColumn(
                'SELECT id FROM articles WHERE id IN ('.implode(',', $ids).') ORDER BY COALESCE(published_ts, created_at) DESC, id DESC',
            ));
        }
        $page = array_slice($ids, max(0, $offset), max(1, min(100, $limit)));

        return ['total' => count($ids), 'items' => $this->load($page), 'mode' => 'hybride'];
    }

    /** @param list<string> $where @param array<string, mixed> $params */
    private function count(array $where, array $params): int
    {
        $sql = 'SELECT COUNT(*) FROM articles a'.([] !== $where ? ' WHERE '.implode(' AND ', $where) : '');

        return (int) $this->em->getConnection()->fetchOne($sql, $params);
    }

    /**
     * Charge les articles dans l'ordre des identifiants donnés.
     *
     * @param list<int> $ids
     *
     * @return list<\App\Domain\Article\Article>
     */
    private function load(array $ids): array
    {
        if ([] === $ids) {
            return [];
        }
        /** @var list<ArticleEntity> $rows */
        $rows = $this->em->createQueryBuilder()->select('a')->from(ArticleEntity::class, 'a')
            ->where('a.id IN (:ids)')->setParameter('ids', $ids)->getQuery()->getResult();
        $byId = [];
        foreach ($rows as $row) {
            $byId[$row->getId()] = $row;
        }

        return array_values(array_map(
            fn (int $id) => $this->articles->toDomain($byId[$id]),
            array_filter($ids, static fn (int $id) => isset($byId[$id])),
        ));
    }

    public function provinceCounts(\DateTimeImmutable $since, ?\DateTimeImmutable $until = null): array
    {
        // Une seule requête : une colonne par province et par (province × thème).
        $select = [];
        foreach (array_keys(RdcCatalog::PROVINCES) as $p) {
            $select[] = "SUM(CASE WHEN provinces LIKE '%,$p,%' THEN 1 ELSE 0 END) AS \"{$p}__total\"";
            $select[] = "SUM(CASE WHEN provinces LIKE '%,$p,%' AND sensitivity = 'high' THEN 1 ELSE 0 END) AS \"{$p}__high\"";
            foreach (array_keys(RdcCatalog::THEMES) as $t) {
                $select[] = "SUM(CASE WHEN provinces LIKE '%,$p,%' AND themes LIKE '%,$t,%' THEN 1 ELSE 0 END) AS \"{$p}__$t\"";
            }
        }
        $sql = 'SELECT '.implode(', ', $select).' FROM articles WHERE COALESCE(published_ts, created_at) >= :since';
        $params = ['since' => $since->format('Y-m-d H:i:s')];
        if (null !== $until) {
            $sql .= ' AND COALESCE(published_ts, created_at) < :until';
            $params['until'] = $until->format('Y-m-d H:i:s');
        }
        $row = $this->em->getConnection()->fetchAssociative($sql, $params) ?: [];

        $out = [];
        foreach (array_keys(RdcCatalog::PROVINCES) as $p) {
            $themes = [];
            foreach (array_keys(RdcCatalog::THEMES) as $t) {
                $themes[$t] = (int) ($row["{$p}__$t"] ?? 0);
            }
            $out[$p] = [
                'total' => (int) ($row["{$p}__total"] ?? 0),
                'high' => (int) ($row["{$p}__high"] ?? 0),
                'themes' => $themes,
            ];
        }

        return $out;
    }

    public function themeCounts(\DateTimeImmutable $since, ?string $province = null): array
    {
        $select = [];
        foreach (array_keys(RdcCatalog::THEMES) as $t) {
            $select[] = "SUM(CASE WHEN themes LIKE '%,$t,%' THEN 1 ELSE 0 END) AS \"$t\"";
        }
        $sql = 'SELECT '.implode(', ', $select).' FROM articles WHERE COALESCE(published_ts, created_at) >= :since';
        $params = ['since' => $since->format('Y-m-d H:i:s')];
        if (null !== $province && RdcCatalog::isProvince($province)) {
            $sql .= ' AND provinces LIKE :p';
            $params['p'] = '%,'.strtoupper($province).',%';
        }
        $row = $this->em->getConnection()->fetchAssociative($sql, $params) ?: [];

        return array_map('intval', array_intersect_key($row, RdcCatalog::THEMES)) + array_fill_keys(array_keys(RdcCatalog::THEMES), 0);
    }

    public function toneCounts(\DateTimeImmutable $since, ?string $province = null): array
    {
        $sql = 'SELECT tone, COUNT(*) AS n FROM articles WHERE tone IS NOT NULL AND COALESCE(published_ts, created_at) >= :since';
        $params = ['since' => $since->format('Y-m-d H:i:s')];
        if (null !== $province) {
            $sql .= ' AND provinces LIKE :p';
            $params['p'] = '%,'.$province.',%';
        }
        $out = array_fill_keys(array_keys(\App\Domain\Article\Article::TONES), 0);
        foreach ($this->em->getConnection()->fetchAllAssociative($sql.' GROUP BY tone', $params) as $r) {
            if (isset($out[$r['tone']])) {
                $out[$r['tone']] = (int) $r['n'];
            }
        }

        return $out;
    }

    public function langCounts(\DateTimeImmutable $since): array
    {
        $rows = $this->em->getConnection()->fetchAllAssociative(
            "SELECT COALESCE(lang, 'inconnue') AS lang, COUNT(*) AS n FROM articles
             WHERE COALESCE(published_ts, created_at) >= :since GROUP BY COALESCE(lang, 'inconnue')",
            ['since' => $since->format('Y-m-d H:i:s')],
        );
        $out = [];
        foreach ($rows as $r) {
            $out[(string) $r['lang']] = (int) $r['n'];
        }
        arsort($out);

        return $out;
    }

    public function unenriched(int $limit): array
    {
        $rows = $this->em->getRepository(ArticleEntity::class)->findBy(['enriched' => false], ['id' => 'DESC'], $limit);

        return array_map($this->articles->toDomain(...), $rows);
    }

    public function sourceStats(?\DateTimeImmutable $since = null): array
    {
        $sql = 'SELECT source_id, COUNT(*) AS n, MAX(created_at) AS last_collected, MAX(published_ts) AS last_published
                FROM articles WHERE source_id IS NOT NULL';
        $params = [];
        if (null !== $since) {
            $sql .= ' AND COALESCE(published_ts, created_at) >= :since';
            $params['since'] = $since->format('Y-m-d H:i:s');
        }
        $sql .= ' GROUP BY source_id';
        $out = [];
        foreach ($this->em->getConnection()->fetchAllAssociative($sql, $params) as $r) {
            $out[(string) $r['source_id']] = [
                'total' => (int) $r['n'],
                'lastCollectedAt' => self::iso($r['last_collected']),
                'lastPublishedAt' => self::iso($r['last_published']),
            ];
        }

        return $out;
    }

    public function between(\DateTimeImmutable $from, \DateTimeImmutable $to, int $excludeId, int $limit = 300): array
    {
        /** @var list<ArticleEntity> $rows */
        $rows = $this->em->createQueryBuilder()
            ->select('a')
            ->addSelect('COALESCE(a.publishedTs, a.createdAt) AS HIDDEN d')
            ->from(ArticleEntity::class, 'a')
            ->where('COALESCE(a.publishedTs, a.createdAt) BETWEEN :from AND :to')
            ->andWhere('a.id <> :id')
            ->setParameter('from', $from)->setParameter('to', $to)->setParameter('id', $excludeId)
            ->orderBy('d', 'DESC')
            ->setMaxResults(max(1, min(1000, $limit)))
            ->getQuery()->getResult();

        return array_map($this->articles->toDomain(...), $rows);
    }

    public function totalArticles(): int
    {
        return (int) $this->em->getConnection()->fetchOne('SELECT COUNT(*) FROM articles');
    }

    private static function iso(mixed $value): ?string
    {
        if (null === $value || '' === $value) {
            return null;
        }
        try {
            return (new \DateTimeImmutable((string) $value))->format(\DateTimeInterface::ATOM);
        } catch (\Throwable) {
            return null;
        }
    }
}
