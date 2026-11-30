<?php

declare(strict_types=1);

namespace App\Domain\Article;

/**
 * Vecteurs de sens des articles (embeddings), stockés à côté des articles.
 * Similarité cosinus : 1 = même sens, 0 = sans rapport.
 */
interface EmbeddingStore
{
    /** @param list<float> $vector */
    public function save(int $articleId, array $vector, string $model): void;

    public function has(int $articleId): bool;

    /**
     * Articles de la fenêtre dont le sens est proche de celui de l'article donné.
     *
     * @return array<int, float> similarité par identifiant d'article, décroissante
     */
    public function similarTo(int $articleId, \DateTimeImmutable $from, \DateTimeImmutable $to, float $minSimilarity, int $limit = 30): array;

    /**
     * Identifiants des articles les plus proches d'un vecteur de requête, parmi ceux qui
     * passent le filtre SQL donné (alias « a » pour la table articles).
     *
     * @param list<float>          $vector
     * @param list<string>         $where
     * @param array<string, mixed> $params
     *
     * @return array<int, float> similarité par identifiant, décroissante
     */
    public function nearest(array $vector, array $where, array $params, float $minSimilarity, int $limit = 200): array;

    /** Similarité cosinus entre deux articles, null si l'un n'a pas de vecteur. */
    public function similarity(int $a, int $b): ?float;

    /** @return list<int> articles sans vecteur, les plus récents d'abord */
    public function missing(int $limit): array;

    public function count(): int;
}
