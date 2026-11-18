<?php

declare(strict_types=1);

namespace App\Domain\Crawl;

interface CrawlJobRepository
{
    public function save(CrawlJob $job): CrawlJob;

    public function latest(): ?CrawlJob;

    public function hasRunning(): bool;
}
