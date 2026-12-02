<?php

declare(strict_types=1);

namespace App\Application\Messaging;

use App\Domain\Article\Article;

/** Couverture médiatique d'une information signalée (voir CoverageReport). */
interface ClaimCoverage
{
    /**
     * @return array{matches: list<array{article: Article, similarity: float}>, confidence: ?array<string, mixed>, searched: bool, sourcesTracked: int}
     */
    public function forClaim(string $claim): array;

    /** @return array<string, string> nom lisible par identifiant de média */
    public function sourceNames(): array;
}
