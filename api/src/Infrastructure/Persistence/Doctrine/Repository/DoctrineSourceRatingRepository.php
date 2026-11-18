<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence\Doctrine\Repository;

use App\Domain\Source\Credibility;
use App\Domain\Source\SourceRatingRepository;
use App\Infrastructure\Persistence\Doctrine\Entity\SourceRatingEntity;
use Doctrine\ORM\EntityManagerInterface;

final class DoctrineSourceRatingRepository implements SourceRatingRepository
{
    /** @var array<string, Credibility>|null */
    private ?array $cache = null;

    public function __construct(private readonly EntityManagerInterface $em)
    {
    }

    public function all(): array
    {
        if (null === $this->cache) {
            $this->cache = [];
            foreach ($this->em->getRepository(SourceRatingEntity::class)->findAll() as $row) {
                $this->cache[$row->sourceId] = self::toDomain($row);
            }
        }

        return $this->cache;
    }

    public function find(string $sourceId): Credibility
    {
        return $this->all()[$sourceId] ?? Credibility::unrated();
    }

    public function save(string $sourceId, Credibility $credibility): void
    {
        $row = $this->em->find(SourceRatingEntity::class, $sourceId) ?? new SourceRatingEntity($sourceId);
        $row->reliability = $credibility->reliability;
        $row->bias = $credibility->bias;
        $row->transparency = $credibility->transparency;
        $row->note = $credibility->note;
        $row->ratedAt = new \DateTimeImmutable();
        $this->em->persist($row);
        $this->em->flush();
        $this->cache = null;
    }

    private static function toDomain(SourceRatingEntity $row): Credibility
    {
        try {
            return new Credibility($row->reliability, $row->bias, $row->transparency, $row->note, $row->ratedAt);
        } catch (\InvalidArgumentException) {
            return Credibility::unrated();
        }
    }
}
