<?php

declare(strict_types=1);

namespace App\Crawler;

use App\Application\Write\IngestArticle\IngestArticleCommand;
use App\Application\Write\IngestArticle\IngestArticleHandler;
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
            $s = 0;
            $k = 0;
            $rejected = [];
            foreach ($articles as $article) {
                if ($saved + $skipped >= $limit) {
                    break;
                }
                if (null !== ($reason = ArticleQuality::reject($article['title'], $article['content'], $article['link']))) {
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

                return [$articles, 'feed'];
            }
        }

        $articles = $this->extractor->extractFromListing($source->url(), $limit);
        foreach ($articles as $i => $article) {
            $articles[$i]['publishedAt'] = FeedReader::normalizeDate($article['publishedAt']);
        }

        return [$articles, 'html'];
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
