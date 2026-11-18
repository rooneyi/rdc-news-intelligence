<?php

declare(strict_types=1);

namespace App\Application\Write\IngestArticle;

final readonly class IngestArticleCommand
{
    /**
     * @param list<string> $categories
     */
    public function __construct(
        public string $title,
        public string $content,
        public ?string $sourceId = null,
        public ?string $link = null,
        public array $categories = [],
        public ?string $image = null,
        public ?string $publishedAt = null,
        public bool $indexInMl = true,
        public ?string $sourceLang = null,
    ) {
    }
}
