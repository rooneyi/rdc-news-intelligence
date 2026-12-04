<?php

declare(strict_types=1);

namespace App\Crawler;

use App\Application\Write\IngestArticle\IngestArticleCommand;
use App\Application\Write\IngestArticle\IngestArticleHandler;
use App\Domain\Article\ArticleRepository;
use App\Domain\Shared\CanonicalUrl;
use App\Domain\Source\Source;
use App\Domain\Source\SourceRepository;
use Psr\Cache\CacheItemPoolInterface;

final class CrawlRunner
{
    /** Collectes vides consécutives avant de mettre une source en pause 24 h. */
    private const PAUSE_AFTER_EMPTY = 5;

    /** Au-dessous de cette longueur, le résumé du flux est complété par la page de l'article. */
    private const MIN_FEED_CONTENT = 400;

    public function __construct(
        private readonly SourceRepository $sources,
        private readonly HtmlArticleExtractor $extractor,
        private readonly FeedReader $feeds,
        private readonly IngestArticleHandler $ingest,
        private readonly CacheItemPoolInterface $cache,
        private readonly ArchiveExplorer $archives,
        private readonly ArticleRepository $articles,
    ) {
    }

    /**
     * @return array{saved: int, skipped: int, note?: string, bySource: list<array<string, mixed>>}
     */
    public function run(int $limit = 50, ?string $sourceId = null): array
    {
        $sources = $this->sources->allEnabled();
        if (null !== $sourceId) {
            $sources = array_values(array_filter(
                $this->sources->all(),
                static fn (Source $s): bool => $s->id() === $sourceId,
            ));
        }

        if ([] === $sources) {
            return ['saved' => 0, 'skipped' => 0, 'note' => 'Aucune source active', 'bySource' => []];
        }

        $perSource = max(1, (int) ceil($limit / count($sources)));
        $saved = 0;
        $skipped = 0;
        $report = [];

        foreach ($sources as $source) {
            if ($saved + $skipped >= $limit) {
                break;
            }
            // Source muette plusieurs fois de suite : en pause 24 h (sauf collecte ciblée).
            $health = $this->cache->getItem('source_empty_'.md5($source->id()));
            $empties = $health->isHit() ? (int) $health->get() : 0;
            if (null === $sourceId && $empties >= self::PAUSE_AFTER_EMPTY) {
                $report[] = ['sourceId' => $source->id(), 'mode' => 'en_pause', 'found' => 0, 'saved' => 0, 'skipped' => 0, 'ms' => 0];
                continue;
            }
            $batchLimit = min($perSource, $limit - ($saved + $skipped));
            $started = microtime(true);
            [$articles, $mode] = $this->collect($source, $batchLimit);
            $health->set([] === $articles ? $empties + 1 : 0);
            $health->expiresAfter([] === $articles && $empties + 1 >= self::PAUSE_AFTER_EMPTY ? 86400 : 7 * 86400);
            $this->cache->save($health);
            [$s, $k, $rejected] = $this->ingestAll($source, $articles, $limit, $saved, $skipped);
            $report[] = [
                'sourceId' => $source->id(),
                'mode' => $mode,
                'found' => count($articles),
                'saved' => $s,
                'skipped' => $k,
                'rejected' => $rejected,
                'ms' => (int) ((microtime(true) - $started) * 1000),
            ];
        }

        return ['saved' => $saved, 'skipped' => $skipped, 'bySource' => $report];
    }

    /**
     * @return array{0: list<array{title: string, content: string, link: string, image: ?string, publishedAt: ?string}>, 1: string}
     */
    public function collect(Source $source, int $limit): array
    {
        $feedUrl = $source->feedUrl();
        if (null === $feedUrl && in_array($source->type(), ['auto', 'wordpress'], true)) {
            $feedUrl = $this->discoveredFeed($source);
        }

        if (null !== $feedUrl) {
            $items = $this->feeds->read($feedUrl, $limit);
            if ([] !== $items) {
                $articles = $this->fromFeedItems($items);

                return [$articles, 'feed'];
            }
        }

        $articles = $this->extractor->extractFromListing($source->url(), $limit);
        foreach ($articles as $i => $article) {
            $articles[$i]['publishedAt'] = FeedReader::normalizeDate($article['publishedAt']);
        }

        return [$articles, 'html'];
    }

    /**
     * Collecte historique : remonte les archives de chaque source (pages suivantes du flux,
     * puis plans du site) pour récupérer le plus d'articles possible, sans doublons.
     *
     * $afterSource est appelé après chaque média avec les totaux courants ; s'il renvoie false,
     * la collecte s'arrête proprement (« interrupted » => true) et pourra reprendre plus tard.
     *
     * @param (callable(int, int): bool)|null $afterSource
     *
     * @return array{saved: int, skipped: int, note?: string, interrupted?: bool, bySource: list<array<string, mixed>>}
     */
    public function backfill(int $limit = 500, ?string $sourceId = null, int $pages = 15, ?callable $afterSource = null, int $maxAgeDays = 365): array
    {
        // Veille d'actualité : au-delà d'un an, les vieilles pages (archives d'émissions, 2012…) sont du bruit.
        $oldest = (new \DateTimeImmutable())->modify('-'.max(1, $maxAgeDays).' days');
        $recent = static function (?string $publishedAt) use ($oldest): bool {
            if (null === $publishedAt) {
                return false;
            }
            try {
                return new \DateTimeImmutable($publishedAt) >= $oldest;
            } catch (\Exception) {
                return false;
            }
        };
        $sources = null === $sourceId
            ? $this->sources->allEnabled()
            : array_values(array_filter($this->sources->all(), static fn (Source $s): bool => $s->id() === $sourceId));
        if ([] === $sources) {
            return ['saved' => 0, 'skipped' => 0, 'note' => 'Aucune source active', 'bySource' => []];
        }

        $perSource = max(1, (int) ceil($limit / count($sources)));
        $saved = 0;
        $skipped = 0;
        $report = [];

        foreach ($sources as $source) {
            if ($saved >= $limit) {
                break;
            }
            $started = microtime(true);
            $budget = min($perSource, $limit - $saved);
            $sourceSaved = 0;
            $sourceSkipped = 0;
            $rejectedAll = [];
            $modes = [];
            // Ici le plafond porte sur les nouveaux articles : les doublons ne consomment rien.
            $add = function (array $batch) use ($source, &$saved, &$skipped, &$sourceSaved, &$sourceSkipped, &$rejectedAll): void {
                [$s, $k, $rejected] = $this->ingestAll($source, $batch, PHP_INT_MAX, $saved, $skipped);
                $sourceSaved += $s;
                $sourceSkipped += $k;
                foreach ($rejected as $reason => $n) {
                    $rejectedAll[$reason] = ($rejectedAll[$reason] ?? 0) + $n;
                }
            };

            // 1. Pages suivantes du flux RSS/Atom.
            $feedUrl = $source->feedUrl();
            if (null === $feedUrl && in_array($source->type(), ['auto', 'wordpress'], true)) {
                $feedUrl = $this->discoveredFeed($source);
            }
            // Curseur par média : une collecte historique reprend là où la précédente s'est arrêtée.
            $cursorItem = $this->cache->getItem('backfill_cursor_'.md5($source->id()));
            $cursor = $cursorItem->isHit() && is_array($cursorItem->get()) ? $cursorItem->get() : ['page' => 1, 'feedDone' => false, 'sitemapDoneUntil' => 0];
            if (null !== $feedUrl && !$cursor['feedDone']) {
                $previous = [];
                $last = $cursor['page'] + $pages - 1;
                for ($page = $cursor['page']; $page <= $last && $sourceSaved < $budget; ++$page) {
                    $cursor['page'] = $page;
                    $items = $this->feeds->read(1 === $page ? $feedUrl : ArchiveExplorer::pagedFeedUrl($feedUrl, $page), 100);
                    $links = array_column($items, 'link');
                    // Fin des archives, ou site qui ignore la pagination (même page renvoyée).
                    if ([] === $items || $links === $previous) {
                        $cursor['feedDone'] = true;
                        break;
                    }
                    $previous = $links;
                    $fresh = array_values(array_filter($items, fn (array $i): bool => null === $this->articles->findByLink(CanonicalUrl::normalize($i['link']))));
                    $sourceSkipped += count($items) - count($fresh);
                    $skipped += count($items) - count($fresh);
                    $batch = array_values(array_filter($this->fromFeedItems($fresh), static fn (array $a): bool => $recent($a['publishedAt'])));
                    $add(array_slice($batch, 0, $budget - $sourceSaved));
                    // Page entière plus vieille que la limite : les suivantes le seront aussi.
                    if ([] === $batch && [] !== $fresh) {
                        $cursor['feedDone'] = true;
                        break;
                    }
                    $cursor['page'] = $page + 1;
                    $modes['flux'] = $page;
                    usleep(300_000);
                }
            }

            // 2. Plans du site (sitemaps) : chaque lien inconnu est lu sur la page de l'article.
            if ($sourceSaved < $budget && $cursor['sitemapDoneUntil'] < time()) {
                $read = 0;
                $exhausted = true;
                foreach ($this->sitemapLinks($source) as $link) {
                    if ($sourceSaved >= $budget || $read >= 3 * $budget) {
                        $exhausted = false;
                        break;
                    }
                    if (null !== ArticleQuality::reject('Titre provisoire suffisamment long', str_repeat('x', 100), $link)
                        || null !== $this->articles->findByLink(CanonicalUrl::normalize($link))) {
                        continue;
                    }
                    ++$read;
                    $page = $this->extractor->extractArticle($link);
                    if (null === $page) {
                        continue;
                    }
                    $page['publishedAt'] = FeedReader::normalizeDate($page['publishedAt']);
                    // Sans date fiable ou trop ancienne : pas un article d'actualité à garder.
                    if (!$recent($page['publishedAt'])) {
                        continue;
                    }
                    $add([$page]);
                    $modes['sitemap'] = $read;
                    usleep(200_000);
                }
            }

            if (isset($exhausted) && $exhausted) {
                // Plan du site parcouru jusqu'au bout : on n'y revient que dans un jour.
                $cursor['sitemapDoneUntil'] = time() + 86400;
            }
            unset($exhausted);
            $cursorItem->set($cursor);
            $cursorItem->expiresAfter(30 * 86400);
            $this->cache->save($cursorItem);

            $report[] = [
                'sourceId' => $source->id(),
                'mode' => [] === $modes ? 'rien' : implode('+', array_keys($modes)),
                'found' => $sourceSaved + $sourceSkipped,
                'saved' => $sourceSaved,
                'skipped' => $sourceSkipped,
                'rejected' => $rejectedAll,
                'ms' => (int) ((microtime(true) - $started) * 1000),
            ];
            if (null !== $afterSource && false === $afterSource($saved, $skipped)) {
                return ['saved' => $saved, 'skipped' => $skipped, 'interrupted' => true, 'bySource' => $report];
            }
        }

        return ['saved' => $saved, 'skipped' => $skipped, 'bySource' => $report];
    }

    /**
     * Filtre et enregistre une liste d'articles d'une source.
     *
     * @param list<array{title: string, content: string, link: string, image: ?string, publishedAt: ?string}> $articles
     *
     * @return array{0: int, 1: int, 2: array<string, int>} nouveaux, ignorés, raisons de rejet
     */
    private function ingestAll(Source $source, array $articles, int $limit, int &$saved, int &$skipped): array
    {
        $s = 0;
        $k = 0;
        $rejected = [];
        foreach ($articles as $article) {
            if ($saved + $skipped >= $limit) {
                break;
            }
            $article['title'] = ArticleBody::cleanTitle($article['title'], (string) $article['link']);
            $article['content'] = ArticleBody::cleanText($article['content']);
            $reason = ArticleQuality::reject($article['title'], $article['content'], $article['link'])
                ?? ArticleQuality::rejectForSource($source->kind(), $article['title'], $article['content']);
            if (null !== $reason) {
                $rejected[$reason] = ($rejected[$reason] ?? 0) + 1;
                ++$skipped;
                ++$k;
                continue;
            }
            try {
                $result = ($this->ingest)(new IngestArticleCommand(
                    title: $article['title'],
                    content: $article['content'],
                    sourceId: $source->id(),
                    link: $article['link'],
                    image: $article['image'],
                    publishedAt: $article['publishedAt'],
                    indexInMl: true,
                    sourceLang: $source->lang(),
                ));
            } catch (\InvalidArgumentException) {
                $result = ['status' => 'skipped'];
            }
            if ('saved' === $result['status']) {
                ++$saved;
                ++$s;
            } else {
                ++$skipped;
                ++$k;
            }
        }

        return [$s, $k, $rejected];
    }

    /**
     * Éléments de flux → articles ; un résumé trop court est complété par la page de l'article.
     *
     * @param list<array{title: string, link: string, summary: string, image: ?string, publishedAt: ?string}> $items
     *
     * @return list<array{title: string, content: string, link: string, image: ?string, publishedAt: ?string}>
     */
    private function fromFeedItems(array $items): array
    {
        $articles = [];
        foreach ($items as $item) {
            $content = $item['summary'];
            $image = $item['image'];
            $published = $item['publishedAt'];
            if (mb_strlen($content) < self::MIN_FEED_CONTENT) {
                $page = $this->extractor->extractArticle($item['link']);
                if (null !== $page) {
                    $content = mb_strlen($page['content']) > mb_strlen($content) ? $page['content'] : $content;
                    $image ??= $page['image'];
                    $published ??= $page['publishedAt'];
                }
            }
            if ('' === trim($content)) {
                continue;
            }
            $articles[] = [
                'title' => $item['title'],
                'content' => $content,
                'link' => $item['link'],
                'image' => $image,
                'publishedAt' => FeedReader::normalizeDate($published),
            ];
        }

        return $articles;
    }

    /**
     * Liens des plans du site, les plus récents d'abord, mis en cache 12 h (un gros site en liste des dizaines de milliers).
     *
     * @return list<string>
     */
    private function sitemapLinks(Source $source): array
    {
        $item = $this->cache->getItem('sitemap_links_'.md5($source->url()));
        if ($item->isHit() && is_array($item->get())) {
            return $item->get();
        }
        $links = $this->archives->sitemapLinks($source->url(), 30000, 40);
        $item->set($links);
        $item->expiresAfter(12 * 3600);
        $this->cache->save($item);

        return $links;
    }

    /** Découverte mise en cache 24 h pour ne pas re-sonder le site à chaque crawl. */
    private function discoveredFeed(Source $source): ?string
    {
        $item = $this->cache->getItem('feed_discovery_'.md5($source->url()));
        if ($item->isHit()) {
            $value = $item->get();

            return is_string($value) && '' !== $value ? $value : null;
        }
        $feed = $this->feeds->discover($source->url());
        $item->set($feed ?? '');
        $item->expiresAfter(86400);
        $this->cache->save($item);

        return $feed;
    }
}
