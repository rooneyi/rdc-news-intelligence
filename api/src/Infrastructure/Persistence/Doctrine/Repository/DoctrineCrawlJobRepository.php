<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence\Doctrine\Repository;

use App\Domain\Crawl\CrawlJob;
use App\Domain\Crawl\CrawlJobRepository;
use App\Infrastructure\Persistence\Doctrine\Entity\CrawlJobEntity;
use Doctrine\ORM\EntityManagerInterface;

final class DoctrineCrawlJobRepository implements CrawlJobRepository
{
    public function __construct(private readonly EntityManagerInterface $em)
    {
    }

    public function save(CrawlJob $job): CrawlJob
    {
        $entity = null !== $job->id()
            ? $this->em->find(CrawlJobEntity::class, $job->id())
            : new CrawlJobEntity();

        if (!$entity instanceof CrawlJobEntity) {
            $entity = new CrawlJobEntity();
        }

        $entity->setStatus($job->status());
        $entity->setLimitValue($job->limit());
        $entity->setSaved($job->saved());
        $entity->setSkipped($job->skipped());
        $entity->setNote($job->note());
        $entity->setStartedAt($job->startedAt());
        $entity->setEndedAt($job->endedAt());

        $this->em->persist($entity);
        $this->em->flush();

        if (null === $job->id() && null !== $entity->getId()) {
            $job->assignId($entity->getId());
        }

        return $job;
    }

    public function latest(): ?CrawlJob
    {
        /** @var CrawlJobEntity|null $entity */
        $entity = $this->em->getRepository(CrawlJobEntity::class)->findOneBy([], ['startedAt' => 'DESC']);

        return $entity ? $this->toDomain($entity) : null;
    }

    public function hasRunning(): bool
    {
        $count = (int) $this->em->createQueryBuilder()
            ->select('COUNT(j.id)')
            ->from(CrawlJobEntity::class, 'j')
            ->where('j.status = :status')
            ->setParameter('status', 'running')
            ->getQuery()
            ->getSingleScalarResult();

        return $count > 0;
    }

    private function toDomain(CrawlJobEntity $entity): CrawlJob
    {
        return new CrawlJob(
            $entity->getId(),
            $entity->getStatus(),
            $entity->getLimitValue(),
            $entity->getSaved(),
            $entity->getSkipped(),
            $entity->getNote(),
            $entity->getStartedAt(),
            $entity->getEndedAt(),
        );
    }
}
