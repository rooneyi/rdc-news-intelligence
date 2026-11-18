<?php

declare(strict_types=1);

namespace App\Application\Read\ListCorpusStats;

use App\Domain\Article\ArticleRepository;

final class ListCorpusStatsHandler
{
    public function __construct(private readonly ArticleRepository $articles)
    {
    }

    /** @return array<string, mixed> */
    public function __invoke(ListCorpusStatsQuery $query): array
    {
        return [
            'total' => $this->articles->countAll(),
            'bySource' => $this->articles->countBySource(),
        ];
    }
}
