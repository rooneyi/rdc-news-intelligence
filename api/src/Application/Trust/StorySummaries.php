<?php

declare(strict_types=1);

namespace App\Application\Trust;

use App\Application\Veille\StoryMatcher;
use App\Domain\Article\Article;
use App\Domain\Article\ArticleRepository;
use App\Domain\Port\MlClientInterface;
use App\Domain\Source\SourceRepository;
use Doctrine\DBAL\Connection;
use Psr\Cache\CacheItemPoolInterface;

/**
 * « Ce que disent les médias » : pour un fait rapporté par au moins deux médias, une synthèse
 * neutre rédigée par le modèle de langage (points communs, divergences, incertitudes).
 * Clé du fait : le plus petit identifiant d'article du groupe. La synthèse est refaite quand
 * le nombre de médias change. Générée en arrière-plan par le worker, jamais pendant une visite.
 */
final class StorySummaries
{
    /** Médias distincts minimum pour qu'une synthèse ait du sens. */
    public const MIN_SOURCES = 2;

    public function __construct(
        private readonly Connection $db,
        private readonly StoryMatcher $stories,
        private readonly ArticleRepository $articles,
        private readonly SourceRepository $sources,
        private readonly MlClientInterface $ml,
        private readonly CacheItemPoolInterface $cache,
    ) {
    }

    /**
     * Synthèse existante pour un groupe d'articles.
     *
     * @param list<int> $articleIds
     *
     * @return array{text: string, sources: int, lang: string, createdAt: string}|null
     */
    public function lookup(array $articleIds): ?array
    {
        if ([] === $articleIds) {
            return null;
        }
        $row = $this->db->fetchAssociative('SELECT text, sources_count, lang, created_at FROM story_summaries WHERE story_key = :k', ['k' => min($articleIds)]);

        return false === $row ? null : ['text' => (string) $row['text'], 'sources' => (int) $row['sources_count'], 'lang' => (string) $row['lang'], 'createdAt' => (string) $row['created_at']];
    }

    /**
     * Rédige les synthèses manquantes ou dépassées des faits récents.
     *
     * @return array{done: int, checked: int, error?: string}
     */
    public function refreshRecent(int $max = 3, int $hours = 48): array
    {
        $pause = $this->cache->getItem('story_summaries_pause');
        if ($pause->isHit()) {
            return ['done' => 0, 'checked' => 0, 'error' => 'pause'];
        }
        $ids = $this->db->fetchFirstColumn(
            'SELECT id FROM articles WHERE created_at >= :since ORDER BY id DESC LIMIT 300',
            ['since' => (new \DateTimeImmutable("-$hours hours"))->format('Y-m-d H:i:s')],
        );
        $done = 0;
        $checked = 0;
        foreach ($ids as $id) {
            if ($done >= $max || $checked >= 40) {
                break;
            }
            $seen = $this->cache->getItem('story_checked_'.$id);
            if ($seen->isHit()) {
                continue;
            }
            ++$checked;
            $seen->set(1);
            $seen->expiresAfter(6 * 3600);
            $this->cache->save($seen);

            $article = $this->articles->find((int) $id);
            if (null === $article) {
                continue;
            }
            $result = $this->summarize($article);
            if ('error' === $result) {
                // Modèle indisponible (pod arrêté…) : on réessaie dans 15 minutes.
                $pause->set(1);
                $pause->expiresAfter(900);
                $this->cache->save($pause);

                return ['done' => $done, 'checked' => $checked, 'error' => 'modèle indisponible'];
            }
            if ('done' === $result) {
                ++$done;
            }
        }

        return ['done' => $done, 'checked' => $checked];
    }

    /** @return 'done'|'skip'|'error' */
    public function summarize(Article $article): string
    {
        $around = $this->stories->around($article);
        if (count($around['sources']) < self::MIN_SOURCES) {
            return 'skip';
        }
        $group = array_merge([$article], array_map(static fn (array $s): Article => $s['article'], $around['story']));
        $ids = array_values(array_filter(array_map(static fn (Article $a): ?int => $a->id(), $group)));
        $existing = $this->lookup($ids);
        if (null !== $existing && $existing['sources'] === count($around['sources'])) {
            return 'skip';
        }

        $names = [];
        foreach ($this->sources->all() as $s) {
            $names[$s->id()] = $s->name();
        }
        // Un article par média (le plus complet), six au plus.
        $bySource = [];
        foreach ($group as $a) {
            $key = (string) $a->sourceId();
            if (!isset($bySource[$key]) || mb_strlen($a->content()) > mb_strlen($bySource[$key]->content())) {
                $bySource[$key] = $a;
            }
        }
        $items = [];
        foreach (array_slice(array_values($bySource), 0, 6) as $a) {
            $items[] = [
                'title' => mb_substr($a->title(), 0, 300),
                'source' => $names[(string) $a->sourceId()] ?? (string) $a->sourceId(),
                'date' => $a->publishedAtDate()->format('Y-m-d'),
                'text' => mb_substr($a->content(), 0, 2500),
            ];
        }
        $res = $this->ml->summarize('story', $items, 'fr');
        $text = trim((string) ($res['text'] ?? ''));
        if (isset($res['error']) || '' === $text) {
            return 'error';
        }
        $this->db->executeStatement(
            'INSERT INTO story_summaries (story_key, article_ids, sources_count, lang, text, model, created_at) VALUES (:k, :ids, :n, :lang, :text, :model, :now)
             ON CONFLICT (story_key) DO UPDATE SET article_ids = EXCLUDED.article_ids, sources_count = EXCLUDED.sources_count, text = EXCLUDED.text, model = EXCLUDED.model, created_at = EXCLUDED.created_at',
            [
                'k' => min($ids), 'ids' => json_encode($ids), 'n' => count($around['sources']), 'lang' => (string) ($res['lang'] ?? 'fr'),
                'text' => $text, 'model' => isset($res['model']) ? (string) $res['model'] : null, 'now' => (new \DateTimeImmutable())->format('Y-m-d H:i:s'),
            ],
        );

        return 'done';
    }
}
