<?php

declare(strict_types=1);

namespace App\Domain\Source;

interface SourceRatingRepository
{
    /** @return array<string, Credibility> notes connues, par identifiant de source */
    public function all(): array;

    public function find(string $sourceId): Credibility;

    public function save(string $sourceId, Credibility $credibility): void;
}
