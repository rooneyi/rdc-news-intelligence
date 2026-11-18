<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence\Doctrine\Entity;

use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Table(name: 'alerts')]
#[ORM\UniqueConstraint(name: 'alerts_rule_article_uidx', columns: ['rule_id', 'article_id'])]
#[ORM\Index(name: 'alerts_created_idx', columns: ['created_at'])]
class AlertEntity
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    public ?int $id = null;

    #[ORM\Column]
    public int $ruleId = 0;

    #[ORM\Column]
    public int $articleId = 0;

    #[ORM\Column(length: 16)]
    public string $status = 'sent';

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    public ?string $error = null;

    #[ORM\Column]
    public \DateTimeImmutable $createdAt;

    public function __construct()
    {
        $this->createdAt = new \DateTimeImmutable();
    }
}
