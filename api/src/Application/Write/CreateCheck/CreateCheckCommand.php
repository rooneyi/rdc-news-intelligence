<?php

declare(strict_types=1);

namespace App\Application\Write\CreateCheck;

use App\Domain\Check\Channel;

final readonly class CreateCheckCommand
{
    /**
     * @param list<string> $provinces filtre strict optionnel (codes province)
     * @param list<string> $themes    filtre strict optionnel (codes thème)
     */
    public function __construct(
        public string $query,
        public Channel $channel = Channel::Web,
        public int $topK = 5,
        public array $provinces = [],
        public array $themes = [],
    ) {
    }
}
