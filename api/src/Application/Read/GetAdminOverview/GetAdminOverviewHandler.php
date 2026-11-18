<?php

declare(strict_types=1);

namespace App\Application\Read\GetAdminOverview;

use App\Domain\Article\ArticleRepository;
use App\Domain\Check\CheckStore;
use App\Domain\Crawl\CrawlJobRepository;
use App\Domain\Source\SourceRepository;

final class GetAdminOverviewHandler
{
    public function __construct(
        private readonly ArticleRepository $articles,
        private readonly SourceRepository $sources,
        private readonly CheckStore $checks,
        private readonly CrawlJobRepository $crawlJobs,
    ) {
    }

    /** @return array<string, mixed> */
    public function __invoke(GetAdminOverviewQuery $query): array
    {
        $latestCrawl = $this->crawlJobs->latest();

        return [
            'articles' => $this->articles->countAll(),
            'sources' => $this->sources->countEnabled(),
            'checks' => $this->checks->countAll(),
            'crawler' => [
                'running' => $this->crawlJobs->hasRunning(),
                'latest' => null === $latestCrawl ? null : [
                    'id' => $latestCrawl->id(),
                    'status' => $latestCrawl->status(),
                    'saved' => $latestCrawl->saved(),
                    'skipped' => $latestCrawl->skipped(),
                    'startedAt' => $latestCrawl->startedAt()->format(\DateTimeInterface::ATOM),
                    'endedAt' => $latestCrawl->endedAt()?->format(\DateTimeInterface::ATOM),
                ],
            ],
        ];
    }
}
