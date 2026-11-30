<?php

declare(strict_types=1);

namespace App\Tests\Unit;

use App\Domain\Article\Article;
use App\Domain\Veille\VeilleReadModel;

/** Modèle de lecture en mémoire pour les tests unitaires (seul between() est utile). */
final class InMemoryReadModel implements VeilleReadModel
{
    /** @param list<Article> $articles */
    public function __construct(private readonly array $articles)
    {
    }

    public function feed(array $provinces, array $themes, ?string $lang, ?string $q, ?\DateTimeImmutable $since, ?string $sourceId, int $limit, int $offset, string $sort = 'date', ?string $tone = null, ?array $queryVector = null): array
    {
        return ['total' => count($this->articles), 'items' => array_slice($this->articles, $offset, $limit)];
    }

    public function between(\DateTimeImmutable $from, \DateTimeImmutable $to, int $excludeId, int $limit = 300): array
    {
        return array_values(array_filter(
            $this->articles,
            static fn (Article $a) => $a->id() !== $excludeId && $a->publishedAtDate() >= $from && $a->publishedAtDate() <= $to,
        ));
    }

    public function provinceCounts(\DateTimeImmutable $since, ?\DateTimeImmutable $until = null): array
    {
        return [];
    }

    public function themeCounts(\DateTimeImmutable $since, ?string $province = null): array
    {
        return [];
    }

    public function langCounts(\DateTimeImmutable $since): array
    {
        return [];
    }

    public function toneCounts(\DateTimeImmutable $since, ?string $province = null): array
    {
        return [];
    }

    public function unenriched(int $limit): array
    {
        return [];
    }

    public function sourceStats(?\DateTimeImmutable $since = null): array
    {
        return [];
    }

    public function totalArticles(): int
    {
        return count($this->articles);
    }
}
