<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence\Doctrine\Entity;

use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Table(name: 'source_ratings')]
class SourceRatingEntity
{
    #[ORM\Id]
    #[ORM\Column(length: 191)]
    public string $sourceId;

    #[ORM\Column(length: 16)]
    public string $reliability = 'unrated';

    #[ORM\Column(length: 16)]
    public string $bias = 'unrated';

    #[ORM\Column(length: 16)]
    public string $transparency = 'unrated';

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    public ?string $note = null;

    #[ORM\Column]
    public \DateTimeImmutable $ratedAt;

    public function __construct(string $sourceId)
    {
        $this->sourceId = $sourceId;
        $this->ratedAt = new \DateTimeImmutable();
    }
}
