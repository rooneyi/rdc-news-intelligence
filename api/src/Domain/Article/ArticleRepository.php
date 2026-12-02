<?php

declare(strict_types=1);

namespace App\Domain\Article;

interface ArticleRepository
{
    public function save(Article $article): Article;

    /**
     * Insertion atomique : renvoie l'article enregistré, ou null s'il existait déjà
     * (même lien canonique ou même empreinte). Sûr en cas de collectes concurrentes.
     */
    public function saveIfNew(Article $article): ?Article;

    /** Enregistre langue, provinces, thèmes et sensibilité calculés après coup. */
    public function updateContext(Article $article): void;

    public function find(int $id): ?Article;

    public function findByHash(ArticleHash $hash): ?Article;

    public function findByLink(string $link): ?Article;

    /** Un article de ce média porte déjà exactement ce titre (casse et espaces ignorés). */
    public function sameTitleExists(string $sourceId, string $title): bool;

    public function countAll(): int;

    /** @return list<array{sourceId: string, count: int}> */
    public function countBySource(): array;
}
