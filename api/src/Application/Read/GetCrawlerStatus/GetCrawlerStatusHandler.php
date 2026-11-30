<?php

declare(strict_types=1);

namespace App\Application\Read\GetCrawlerStatus;

use App\Application\Crawl\CrawlQueue;
use App\Domain\Article\ArticleRepository;
use App\Domain\Article\EmbeddingStore;
use App\Domain\Crawl\CrawlJobRepository;
use App\Domain\Source\SourceRepository;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

final class GetCrawlerStatusHandler
{
    public function __construct(
        private readonly CrawlJobRepository $jobs,
        private readonly SourceRepository $sources,
        private readonly CrawlQueue $queue,
        private readonly EmbeddingStore $embeddings,
        private readonly ArticleRepository $articles,
        #[Autowire('%env(default:crawler_mode_default:CRAWLER_MODE)%')]
        private readonly string $mode = 'sync',
    ) {
    }

    /** @return array<string, mixed> */
    public function __invoke(GetCrawlerStatusQuery $query): array
    {
        $latest = $this->jobs->latest();

        return [
            'running' => $this->jobs->hasRunning(),
            'pending' => $this->queue->pending(),
            'mode' => $this->mode,
            'lastScheduledAt' => $this->queue->lastScheduledAt()?->format(\DateTimeInterface::ATOM),
            'vectors' => $this->embeddings->count(),
            'articles' => $this->articles->countAll(),
            'sourcesEnabled' => $this->sources->countEnabled(),
            'latest' => null === $latest ? null : [
                'id' => $latest->id(),
                'status' => $latest->status(),
                'limit' => $latest->limit(),
                'saved' => $latest->saved(),
                'skipped' => $latest->skipped(),
                'note' => $latest->note(),
                'startedAt' => $latest->startedAt()->format(\DateTimeInterface::ATOM),
                'endedAt' => $latest->endedAt()?->format(\DateTimeInterface::ATOM),
            ],
        ];
    }
}
