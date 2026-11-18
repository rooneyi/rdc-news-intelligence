<?php

declare(strict_types=1);

namespace App\Domain\Veille;

interface WatchRuleRepository
{
    public function save(WatchRule $rule): WatchRule;

    public function find(int $id): ?WatchRule;

    /** @return list<WatchRule> */
    public function all(): array;

    /** @return list<WatchRule> */
    public function active(): array;

    /** @return list<WatchRule> */
    public function byTarget(string $channel, string $target): array;

    public function delete(int $id): void;
}
