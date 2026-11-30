<?php

declare(strict_types=1);

namespace App\Domain\Veille;

use App\Domain\Article\Article;

/** Requêtes de lecture pour le tableau de bord de veille. */
interface VeilleReadModel
{
    /**
     * @param list<string> $provinces
     * @param list<string> $themes
     *
     * @return array{total: int, items: list<Article>}
     */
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
    ): array;

    /**
     * Articles publiés dans une fenêtre de temps (candidats pour le fil de l'histoire et le recoupement).
     *
     * @return list<Article>
     */
    public function between(\DateTimeImmutable $from, \DateTimeImmutable $to, int $excludeId, int $limit = 300): array;

    /**
     * Nombre d'articles par province et par thème sur une période.
     *
     * @return array<string, array{total: int, high: int, themes: array<string, int>}>
     */
    public function provinceCounts(\DateTimeImmutable $since, ?\DateTimeImmutable $until = null): array;

    /** @return array<string, int> */
    public function themeCounts(\DateTimeImmutable $since, ?string $province = null): array;

    /** @return array<string, int> */
    public function langCounts(\DateTimeImmutable $since): array;

    /**
     * Articles enrichis par ton sur la période (negative, neutral, positive).
     *
     * @return array<string, int>
     */
    public function toneCounts(\DateTimeImmutable $since, ?string $province = null): array;

    /** @return list<Article> */
    public function unenriched(int $limit): array;

    /**
     * Par source : nombre d'articles, dernier article collecté et dernière publication.
     *
     * @return array<string, array{total: int, lastCollectedAt: ?string, lastPublishedAt: ?string}>
     */
    public function sourceStats(?\DateTimeImmutable $since = null): array;

    public function totalArticles(): int;
}
