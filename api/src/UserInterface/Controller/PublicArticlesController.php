<?php

declare(strict_types=1);

namespace App\UserInterface\Controller;

use App\Application\Trust\ConfidenceIndex;
use App\Domain\Article\Article;
use App\Domain\Article\EmbeddingStore;
use App\Domain\Port\MlClientInterface;
use App\Application\Veille\StoryMatcher;
use App\Domain\Article\ArticleRepository;
use App\Domain\Rdc\RdcCatalog;
use App\Domain\Source\Credibility;
use App\Domain\Source\SourceRatingRepository;
use App\Domain\Source\SourceRepository;
use App\Domain\Veille\VeilleReadModel;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Consultation publique du corpus (sans compte) : liste filtrable, facettes, chiffres clés.
 * La carte, la note de veille et les alertes restent réservées aux clients (/api/v1/veille).
 */
final class PublicArticlesController
{
    private const PUBLIC_MAX_LIMIT = 30;

    /** Longueur de l'aperçu public : le texte complet reste chez l'éditeur (lien « Lire sur … »). */
    private const PREVIEW_CHARS = 1200;

    public function __construct(
        private readonly VeilleReadModel $read,
        private readonly SourceRepository $sources,
        private readonly ArticleRepository $articles,
        private readonly StoryMatcher $stories,
        private readonly SourceRatingRepository $ratings,
        private readonly ConfidenceIndex $confidence,
        private readonly \App\Application\Trust\StorySummaries $summaries,
        private readonly MlClientInterface $ml,
        private readonly EmbeddingStore $embeddings,
    ) {
    }

    /** Fiche d'un article : aperçu, fil de l'histoire, recoupement, articles du même thème. */
    #[Route('/api/v1/articles/{id}', name: 'api_v1_article', methods: ['GET'], requirements: ['id' => '\d+'])]
    public function show(int $id): JsonResponse
    {
        $article = $this->articles->find($id);
        if (null === $article) {
            return new JsonResponse(['error' => 'Article introuvable'], 404);
        }
        $around = $this->stories->around($article);
        $source = null !== $article->sourceId() ? $this->sources->findById($article->sourceId()) : null;
        $content = trim($article->content());
        $preview = mb_strlen($content) > self::PREVIEW_CHARS
            ? rtrim(mb_substr($content, 0, self::PREVIEW_CHARS)).'…'
            : $content;
        $names = [];
        $catalog = [];
        foreach ($this->sources->all() as $s) {
            $names[$s->id()] = $s->name();
            $catalog[$s->id()] = $s;
        }

        return new JsonResponse([
            'article' => $article->toArray(320) + [
                'preview' => $preview,
                'truncated' => mb_strlen($content) > self::PREVIEW_CHARS,
                'source' => null === $source ? null : [
                    'id' => $source->id(),
                    'name' => $source->name(),
                    'kind' => $source->kind(),
                    'url' => $source->url(),
                    'authority' => $source->isAuthority(),
                    'credibility' => $this->ratings->find($source->id())->toArray(),
                ],
            ],
            'story' => array_map(static fn ($s) => $s['article']->toArray(160) + ['score' => $s['score']], $around['story']),
            'related' => array_map(static fn ($a) => $a->toArray(220), $around['related']),
            'confidence' => $this->confidence->assess($around['sources'], $this->ratings->all(), $catalog),
            // « Ce que disent les médias » : synthèse IA du fait, si plusieurs médias le rapportent.
            'storySummary' => $this->summaries->lookup(array_values(array_filter(array_merge(
                [$article->id()],
                array_map(static fn ($st) => $st['article']->id(), $around['story']),
            )))),
            'corroboration' => [
                'sources' => array_map(static fn ($id) => ['id' => $id, 'name' => $names[$id] ?? $id], $around['sources']),
                'count' => count($around['sources']),
                'level' => match (true) {
                    count($around['sources']) >= 3 => 'large',
                    2 === count($around['sources']) => 'partiel',
                    default => 'unique',
                },
            ],
        ], 200, ['Cache-Control' => 'public, max-age=120']);
    }

    #[Route('/api/v1/articles', name: 'api_v1_articles', methods: ['GET'])]
    public function list(Request $request): JsonResponse
    {
        $limit = max(1, min(self::PUBLIC_MAX_LIMIT, (int) $request->query->get('limit', 20)));
        $page = max(1, min(200, (int) $request->query->get('page', 1)));
        $lang = (string) $request->query->get('lang', '');
        $q = trim((string) $request->query->get('q', ''));
        // Recherche par le sens quand des vecteurs existent et que le service ML répond.
        $vector = '' !== $q && $this->embeddings->count() > 0 ? $this->ml->embed($q) : [];
        $result = $this->read->feed(
            RdcCatalog::provinces((string) $request->query->get('province', '')),
            RdcCatalog::themes((string) $request->query->get('theme', '')),
            isset(RdcCatalog::LANGS[$lang]) ? $lang : null,
            '' === $q ? null : mb_substr($q, 0, 120),
            $this->since($request),
            ((string) $request->query->get('source', '')) ?: null,
            $limit,
            ($page - 1) * $limit,
            'pertinence' === $request->query->get('sort') ? 'pertinence' : 'date',
            isset(Article::TONES[$tone = (string) $request->query->get('tone', '')]) ? $tone : null,
            [] !== $vector ? $vector : null,
        );

        return new JsonResponse([
            'total' => $result['total'],
            'search' => '' === $q ? null : ($result['mode'] ?? 'mots-cles'),
            'page' => $page,
            'limit' => $limit,
            'items' => array_map(fn ($a) => $a->toArray(320) + [
                'sourceReliability' => null === $a->sourceId() ? 'unrated' : $this->ratings->find($a->sourceId())->reliability,
            ], $result['items']),
        ], 200, ['Cache-Control' => 'public, max-age=60']);
    }

    /** Compteurs affichés à côté de chaque filtre (sur la période choisie). */
    #[Route('/api/v1/articles/facets', name: 'api_v1_articles_facets', methods: ['GET'])]
    public function facets(Request $request): JsonResponse
    {
        $since = $this->since($request) ?? new \DateTimeImmutable('-365 days');
        $byProvince = $this->read->provinceCounts($since);
        $sources = [];
        $names = [];
        foreach ($this->sources->all() as $s) {
            $names[$s->id()] = $s->name();
        }
        foreach ($this->read->sourceStats($since) as $id => $stat) {
            $sources[] = ['code' => $id, 'label' => $names[$id] ?? $id, 'count' => $stat['total']];
        }
        usort($sources, static fn ($a, $b) => $b['count'] <=> $a['count']);

        return new JsonResponse([
            'provinces' => array_map(
                static fn (string $code) => ['code' => $code, 'label' => RdcCatalog::PROVINCES[$code]['name'], 'count' => $byProvince[$code]['total']],
                array_keys(RdcCatalog::PROVINCES),
            ),
            'themes' => array_map(
                static fn (string $code, int $n) => ['code' => $code, 'label' => RdcCatalog::THEMES[$code]['label'], 'count' => $n],
                array_keys($counts = $this->read->themeCounts($since)),
                array_values($counts),
            ),
            'langs' => array_map(
                static fn (string $code, int $n) => ['code' => $code, 'label' => RdcCatalog::LANGS[$code] ?? $code, 'count' => $n],
                array_keys($langs = array_intersect_key($this->read->langCounts($since), RdcCatalog::LANGS)),
                array_values($langs),
            ),
            'sources' => $sources,
            'tones' => array_map(
                static fn (string $code, int $n) => ['code' => $code, 'label' => Article::TONES[$code], 'count' => $n],
                array_keys($tones = $this->read->toneCounts($since)),
                array_values($tones),
            ),
        ], 200, ['Cache-Control' => 'public, max-age=300']);
    }

    /** Chiffres clés de la page d'accueil. */
    #[Route('/api/v1/stats', name: 'api_v1_stats', methods: ['GET'])]
    public function stats(): JsonResponse
    {
        $week = $this->read->provinceCounts(new \DateTimeImmutable('-7 days'));
        $covered = count(array_filter($week, static fn ($p) => $p['total'] > 0));

        return new JsonResponse([
            'articles' => $this->read->totalArticles(),
            'sources' => $this->sources->countEnabled(),
            'provinces' => count(RdcCatalog::PROVINCES),
            'provincesCoveredThisWeek' => $covered,
            'langs' => count(RdcCatalog::LANGS),
        ], 200, ['Cache-Control' => 'public, max-age=300']);
    }

    private function since(Request $request): ?\DateTimeImmutable
    {
        $days = (int) $request->query->get('days', 0);

        return $days > 0 ? new \DateTimeImmutable('-'.min(365, $days).' days') : null;
    }
}
