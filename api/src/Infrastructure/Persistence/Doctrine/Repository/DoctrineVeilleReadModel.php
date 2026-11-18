<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence\Doctrine\Repository;

use App\Domain\Rdc\RdcCatalog;
use App\Domain\Veille\VeilleReadModel;
use App\Infrastructure\Persistence\Doctrine\Entity\ArticleEntity;
use Doctrine\ORM\EntityManagerInterface;

final class DoctrineVeilleReadModel implements VeilleReadModel
{
    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly DoctrineArticleRepository $articles,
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
    ): array {
        $qb = $this->em->createQueryBuilder()->from(ArticleEntity::class, 'a');

        if ([] !== $provinces) {
            $or = $qb->expr()->orX();
            foreach (array_values($provinces) as $i => $code) {
                $or->add("a.provinces LIKE :p$i");
                $qb->setParameter("p$i", '%,'.$code.',%');
            }
            $qb->andWhere($or);
        }
        if ([] !== $themes) {
            $or = $qb->expr()->orX();
            foreach (array_values($themes) as $i => $code) {
                $or->add("a.themes LIKE :t$i");
                $qb->setParameter("t$i", '%,'.$code.',%');
            }
            $qb->andWhere($or);
        }
        if (null !== $lang && isset(RdcCatalog::LANGS[$lang])) {
            $qb->andWhere('a.lang = :lang')->setParameter('lang', $lang);
        }
        if (null !== $sourceId && '' !== $sourceId) {
            $qb->andWhere('a.sourceId = :src')->setParameter('src', $sourceId);
        }
        if (null !== $q && '' !== trim($q)) {
            $qb->andWhere('LOWER(a.title) LIKE :q OR LOWER(a.content) LIKE :q')
                ->setParameter('q', '%'.mb_strtolower(trim($q)).'%');
        }
        if (null !== $since) {
            $qb->andWhere('COALESCE(a.publishedTs, a.createdAt) >= :since')->setParameter('since', $since);
        }

        $total = (int) (clone $qb)->select('COUNT(a.id)')->getQuery()->getSingleScalarResult();
        /** @var list<ArticleEntity> $rows */
        $qb->select('a')->addSelect('COALESCE(a.publishedTs, a.createdAt) AS HIDDEN sortDate');
        // Pertinence : le mot cherché dans le titre passe avant le mot cherché dans le texte, puis la date.
        if ('pertinence' === $sort && null !== $q && '' !== trim($q)) {
            $qb->addSelect('(CASE WHEN LOWER(a.title) LIKE :q THEN 0 ELSE 1 END) AS HIDDEN rank')->orderBy('rank', 'ASC')->addOrderBy('sortDate', 'DESC');
        } else {
            $qb->orderBy('sortDate', 'DESC');
        }
        $rows = $qb
            ->setFirstResult(max(0, $offset))
            ->setMaxResults(max(1, min(100, $limit)))
            ->getQuery()
            ->getResult();

        return ['total' => $total, 'items' => array_map($this->articles->toDomain(...), $rows)];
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
