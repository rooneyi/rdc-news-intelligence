<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence\Doctrine\Entity;

use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Table(name: 'crawl_jobs')]
#[ORM\Index(name: 'crawl_jobs_status_idx', columns: ['status'])]
class CrawlJobEntity
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 32)]
    private string $status = 'running';

    #[ORM\Column]
    private int $limitValue = 50;

    #[ORM\Column]
    private int $saved = 0;

    #[ORM\Column]
    private int $skipped = 0;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $note = null;

    #[ORM\Column]
    private \DateTimeImmutable $startedAt;

    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $endedAt = null;

    #[ORM\Column(length: 100, nullable: true)]
    private ?string $sourceId = null;

    #[ORM\Column(name: '`trigger`', length: 16, options: ['default' => 'manuel'])]
    private string $trigger = 'manuel';

    public function __construct()
    {
        $this->startedAt = new \DateTimeImmutable();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getStatus(): string
    {
        return $this->status;
    }

    public function setStatus(string $status): void
    {
        $this->status = $status;
    }

    public function getLimitValue(): int
    {
        return $this->limitValue;
    }

    public function setLimitValue(int $limitValue): void
    {
        $this->limitValue = $limitValue;
    }

    public function getSaved(): int
    {
        return $this->saved;
    }

    public function setSaved(int $saved): void
    {
        $this->saved = $saved;
    }

    public function getSkipped(): int
    {
        return $this->skipped;
    }

    public function setSkipped(int $skipped): void
    {
        $this->skipped = $skipped;
    }

    public function getNote(): ?string
    {
        return $this->note;
    }

    public function setNote(?string $note): void
    {
        $this->note = $note;
    }

    public function getStartedAt(): \DateTimeImmutable
    {
        return $this->startedAt;
    }

    public function setStartedAt(\DateTimeImmutable $startedAt): void
    {
        $this->startedAt = $startedAt;
    }

    public function getEndedAt(): ?\DateTimeImmutable
    {
        return $this->endedAt;
    }

    public function setEndedAt(?\DateTimeImmutable $endedAt): void
    {
        $this->endedAt = $endedAt;
    }
}
