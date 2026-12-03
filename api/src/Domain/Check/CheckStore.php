<?php

declare(strict_types=1);

namespace App\Domain\Check;

interface CheckStore
{
    public function save(CheckRequest $check): CheckRequest;

    public function countAll(): int;

    /** @return list<CheckRequest> */
    public function latest(int $limit = 20): array;

    /** Données du radar des rumeurs : personne (empreinte, jamais le numéro), langue, couverture trouvée. */
    public function annotate(int $id, ?string $chatHash, ?string $lang, ?string $coverage): void;
}
