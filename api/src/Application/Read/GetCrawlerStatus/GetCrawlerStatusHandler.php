<?php

declare(strict_types=1);

namespace App\Application\Read\GetCrawlerStatus;

use App\Domain\Crawl\CrawlJobRepository;
use App\Domain\Source\SourceRepository;

final class GetCrawlerStatusHandler
{
    public function __construct(
        private readonly CrawlJobRepository $jobs,
        private readonly SourceRepository $sources,
    ) {
    }

    /** @return array<string, mixed> */
    public function __invoke(GetCrawlerStatusQuery $query): array
    {
        $latest = $this->jobs->latest();

        return [
            'running' => $this->jobs->hasRunning(),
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
