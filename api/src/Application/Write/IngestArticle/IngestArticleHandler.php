<?php

declare(strict_types=1);

namespace App\Application\Write\IngestArticle;

use App\Application\Veille\AlertDispatcher;
use App\Domain\Article\Article;
use App\Domain\Article\ArticleRepository;
use App\Domain\Article\EmbeddingStore;
use App\Domain\Port\MlClientInterface;
use Psr\Log\LoggerInterface;

final class IngestArticleHandler
{
    public function __construct(
        private readonly ArticleRepository $articles,
        private readonly MlClientInterface $mlClient,
        private readonly AlertDispatcher $alerts,
        private readonly LoggerInterface $logger,
        private readonly EmbeddingStore $embeddings,
    ) {
    }

    /**
     * @return array{status: string, article?: Article, reason?: string, alerts?: int}
     */
    public function __invoke(IngestArticleCommand $command): array
    {
        $article = Article::create(
            $command->title,
            $command->content,
            $command->sourceId,
            $command->link,
            $command->categories,
            $command->image,
            $command->publishedAt,
            null,
            $command->sourceLang,
        );

        if (null !== $article->link() && null !== $this->articles->findByLink($article->link())) {
            return ['status' => 'skipped', 'reason' => 'link_exists'];
        }
        if (null !== $this->articles->findByHash($article->hash())) {
            return ['status' => 'skipped', 'reason' => 'hash_exists'];
        }
        // Même article sous une autre adresse (variante d'URL, doublon « -0 ») ou page générique
        // répétée (« Petites annonces », « Journal de midi ») : un seul exemplaire par média.
        if (null !== $article->sourceId() && $this->articles->sameTitleExists($article->sourceId(), $article->title())) {
            return ['status' => 'skipped', 'reason' => 'same_title'];
        }

        // Les vérifications ci-dessus donnent la raison ; l'insertion atomique garantit l'unicité
        // même quand deux collectes tournent en même temps.
        $saved = $this->articles->saveIfNew($article);
        if (null === $saved) {
            return ['status' => 'skipped', 'reason' => 'duplicate'];
        }
        $alerts = 0;

        if ($command->indexInMl) {
            // L'indexation renvoie aussi le contexte RDC (langue, provinces, thèmes).
            $result = $this->mlClient->indexArticle($saved);
            if (is_array($result['embedding'] ?? null) && [] !== $result['embedding']) {
                $this->embeddings->save((int) $saved->id(), $result['embedding'], (string) ($result['model'] ?? 'inconnu'));
            }
            $context = is_array($result['context'] ?? null) ? $result['context'] : null;
            if (null === $context) {
                $context = $this->mlClient->enrich($saved->title(), $saved->content());
            }
            if ([] !== ($context ?? [])) {
                $saved->applyContext($context);
                $this->articles->updateContext($saved);
                try {
                    $alerts = $this->alerts->dispatch($saved);
                } catch (\Throwable $e) {
                    // Une alerte en échec ne doit jamais bloquer la collecte.
                    $this->logger->error('[Veille] alertes en échec', ['error' => $e->getMessage()]);
                }
            }
        }

        return ['status' => 'saved', 'article' => $saved, 'alerts' => $alerts];
    }
}
