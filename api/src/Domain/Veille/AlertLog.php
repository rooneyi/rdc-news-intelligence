<?php

declare(strict_types=1);

namespace App\Domain\Veille;

interface AlertLog
{
    public function record(int $ruleId, int $articleId, string $status, ?string $error = null): void;

    public function exists(int $ruleId, int $articleId): bool;

    public function countSince(int $ruleId, \DateTimeImmutable $since): int;

    /** @return list<array<string, mixed>> */
    public function latest(int $limit = 50): array;
}
