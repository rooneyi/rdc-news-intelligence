<?php

declare(strict_types=1);

namespace App\Domain\Shared;

final readonly class Url
{
    public string $value;

    public function __construct(string $value)
    {
        $trimmed = trim($value);
        if ('' === $trimmed || false === filter_var($trimmed, FILTER_VALIDATE_URL)) {
            throw new \InvalidArgumentException('URL invalide.');
        }
        $this->value = $trimmed;
    }

    public function __toString(): string
    {
        return $this->value;
    }
}
