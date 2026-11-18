<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence\Doctrine\Entity;

use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Table(name: 'watch_rules')]
#[ORM\Index(name: 'watch_rules_active_idx', columns: ['active'])]
class WatchRuleEntity
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    public ?int $id = null;

    #[ORM\Column(length: 120)]
    public string $name = '';

    #[ORM\Column(length: 255, nullable: true)]
    public ?string $provinces = null;

    #[ORM\Column(length: 255, nullable: true)]
    public ?string $themes = null;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    public ?string $keywords = null;

    #[ORM\Column(length: 16)]
    public string $channel = 'whatsapp';

    #[ORM\Column(type: Types::TEXT)]
    public string $target = '';

    #[ORM\Column(options: ['default' => false])]
    public bool $highOnly = false;

    #[ORM\Column(options: ['default' => true])]
    public bool $active = true;

    #[ORM\Column]
    public \DateTimeImmutable $createdAt;

    #[ORM\Column(nullable: true)]
    public ?\DateTimeImmutable $lastTriggeredAt = null;

    public function __construct()
    {
        $this->createdAt = new \DateTimeImmutable();
    }
}
