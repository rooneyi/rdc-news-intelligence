<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence\Doctrine\Repository;

use App\Domain\Check\Channel;
use App\Domain\Check\CheckRequest;
use App\Domain\Check\CheckStore;
use App\Infrastructure\Persistence\Doctrine\Entity\CheckRequestEntity;
use Doctrine\ORM\EntityManagerInterface;

final class DoctrineCheckStore implements CheckStore
{
    public function __construct(private readonly EntityManagerInterface $em)
    {
    }

    public function save(CheckRequest $check): CheckRequest
    {
        $entity = new CheckRequestEntity();
        $entity->setQuery($check->query());
        $entity->setChannel($check->channel()->value);
        $entity->setStatus($check->status() ?? 'pending');
        $entity->setCreatedAt($check->createdAt());

        $this->em->persist($entity);
        $this->em->flush();

        if (null !== $entity->getId()) {
            $check->assignId($entity->getId());
        }

        return $check;
    }

    public function annotate(int $id, ?string $chatHash, ?string $lang, ?string $coverage): void
    {
        $this->em->getConnection()->executeStatement(
            'UPDATE check_requests SET chat_hash = :h, lang = :l, coverage = :c WHERE id = :id',
            ['h' => $chatHash, 'l' => $lang, 'c' => $coverage, 'id' => $id],
        );
    }

    public function feedback(int $id, bool $helpful): void
    {
        $this->em->getConnection()->executeStatement(
            'UPDATE check_requests SET helpful = :h, feedback_at = :t WHERE id = :id',
            ['h' => $helpful, 't' => (new \DateTimeImmutable())->format('Y-m-d H:i:s'), 'id' => $id],
            ['h' => \Doctrine\DBAL\ParameterType::BOOLEAN],
        );
    }

    public function countAll(): int
    {
        return (int) $this->em->createQueryBuilder()
            ->select('COUNT(c.id)')
            ->from(CheckRequestEntity::class, 'c')
            ->getQuery()
            ->getSingleScalarResult();
    }

    public function latest(int $limit = 20): array
    {
        /** @var list<CheckRequestEntity> $rows */
        $rows = $this->em->getRepository(CheckRequestEntity::class)->findBy([], ['createdAt' => 'DESC'], $limit);
        $out = [];
        foreach ($rows as $row) {
            $channel = Channel::tryFrom($row->getChannel()) ?? Channel::Web;
            $check = new CheckRequest($row->getId(), $row->getQuery(), $channel, $row->getCreatedAt(), $row->getStatus());
            $out[] = $check;
        }

        return $out;
    }
}
