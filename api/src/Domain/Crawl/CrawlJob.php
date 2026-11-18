<?php

declare(strict_types=1);

namespace App\Domain\Crawl;

final class CrawlJob
{
    public function __construct(
        private ?int $id,
        private string $status,
        private int $limit,
        private int $saved,
        private int $skipped,
        private ?string $note,
        private \DateTimeImmutable $startedAt,
        private ?\DateTimeImmutable $endedAt = null,
    ) {
    }

    public static function start(int $limit = 50): self
    {
        return new self(null, 'running', max(1, $limit), 0, 0, null, new \DateTimeImmutable());
    }

    public function id(): ?int
    {
        return $this->id;
    }

    public function assignId(int $id): void
    {
        $this->id = $id;
    }

    public function status(): string
    {
        return $this->status;
    }

    public function limit(): int
    {
        return $this->limit;
    }

    public function saved(): int
    {
        return $this->saved;
    }

    public function skipped(): int
    {
        return $this->skipped;
    }

    public function note(): ?string
    {
        return $this->note;
    }

    public function startedAt(): \DateTimeImmutable
    {
        return $this->startedAt;
    }

    public function endedAt(): ?\DateTimeImmutable
    {
        return $this->endedAt;
    }

    public function complete(int $saved, int $skipped, ?string $note = null): void
    {
        $this->status = 'completed';
        $this->saved = $saved;
        $this->skipped = $skipped;
        $this->note = $note;
        $this->endedAt = new \DateTimeImmutable();
    }

    public function fail(string $note): void
    {
        $this->status = 'failed';
        $this->note = $note;
        $this->endedAt = new \DateTimeImmutable();
    }
}
