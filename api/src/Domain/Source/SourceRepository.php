<?php

declare(strict_types=1);

namespace App\Domain\Source;

interface SourceRepository
{
    /** @return list<Source> */
    public function all(): array;

    /** @return list<Source> */
    public function allEnabled(): array;

    public function findById(string $id): ?Source;

    public function countEnabled(): int;
}
