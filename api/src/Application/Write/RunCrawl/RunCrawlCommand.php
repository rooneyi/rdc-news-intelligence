<?php

declare(strict_types=1);

namespace App\Application\Write\RunCrawl;

final readonly class RunCrawlCommand
{
    public function __construct(
        public int $limit = 50,
        public ?string $sourceId = null,
    ) {
    }
}
