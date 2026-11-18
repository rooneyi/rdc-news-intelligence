<?php

declare(strict_types=1);

namespace App\Domain\Check;

final class CheckRequest
{
    public function __construct(
        private ?int $id,
        private string $query,
        private Channel $channel,
        private \DateTimeImmutable $createdAt,
        private ?string $status = 'pending',
    ) {
    }

    public static function create(string $query, Channel $channel = Channel::Web): self
    {
        $query = trim($query);
        if ('' === $query) {
            throw new \InvalidArgumentException('La question est obligatoire.');
        }
        if (strlen($query) > 8000) {
            throw new \InvalidArgumentException('La question ne peut pas dépasser 8 000 octets.');
        }

        return new self(null, $query, $channel, new \DateTimeImmutable(), 'pending');
    }

    public function id(): ?int
    {
        return $this->id;
    }

    public function assignId(int $id): void
    {
        $this->id = $id;
    }

    public function query(): string
    {
        return $this->query;
    }

    public function channel(): Channel
    {
        return $this->channel;
    }

    public function createdAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function status(): ?string
    {
        return $this->status;
    }

    public function markCompleted(): void
    {
        $this->status = 'completed';
    }

    public function markFailed(): void
    {
        $this->status = 'failed';
    }
}
