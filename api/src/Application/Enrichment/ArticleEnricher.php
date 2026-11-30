<?php

declare(strict_types=1);

namespace App\Application\Enrichment;

use App\Domain\Article\Article;
use App\Domain\Article\ArticleRepository;
use App\Domain\Article\EmbeddingStore;
use App\Domain\Port\MlClientInterface;
use App\Domain\Veille\VeilleReadModel;

/**
 * Passe les articles au service ML : contexte RDC (langue, provinces, thèmes, ton) et vecteur de sens.
 * Utilisé par la commande app:articles:enrich et par le worker de collecte (rattrapage continu).
 */
final class ArticleEnricher
{
    public function __construct(
        private readonly VeilleReadModel $read,
        private readonly ArticleRepository $articles,
        private readonly MlClientInterface $ml,
        private readonly EmbeddingStore $embeddings,
    ) {
    }

    /**
     * @return array{done: int, vectors: int, failed: int, pending: int}
     */
    public function run(int $limit, bool $includeMissingVectors = true): array
    {
        $todo = [];
        foreach ($this->read->unenriched($limit) as $article) {
            $todo[(int) $article->id()] = $article;
        }
        if ($includeMissingVectors && count($todo) < $limit) {
            foreach ($this->embeddings->missing($limit - count($todo)) as $id) {
                if (!isset($todo[$id]) && null !== ($article = $this->articles->find($id))) {
                    $todo[$id] = $article;
                }
            }
        }

        $done = 0;
        $vectors = 0;
        $failed = 0;
        foreach ($todo as $article) {
            $outcome = $this->enrich($article);
            $done += $outcome['context'] ? 1 : 0;
            $vectors += $outcome['vector'] ? 1 : 0;
            if (!$outcome['context'] && !$outcome['vector']) {
                ++$failed;
                // Service ML indisponible : inutile d'insister sur le reste du lot.
                break;
            }
        }

        return ['done' => $done, 'vectors' => $vectors, 'failed' => $failed, 'pending' => count($todo) - $done];
    }

    /** @return array{context: bool, vector: bool} */
    public function enrich(Article $article): array
    {
        $result = $this->ml->indexArticle($article);
        $vector = false;
        if (is_array($result['embedding'] ?? null) && [] !== $result['embedding']) {
            $this->embeddings->save((int) $article->id(), $result['embedding'], (string) ($result['model'] ?? 'inconnu'));
            $vector = true;
        }
        $context = is_array($result['context'] ?? null) ? $result['context'] : $this->ml->enrich($article->title(), $article->content());
        if ([] === $context) {
            return ['context' => false, 'vector' => $vector];
        }
        $article->applyContext($context);
        $this->articles->updateContext($article);

        return ['context' => true, 'vector' => $vector];
    }
}
