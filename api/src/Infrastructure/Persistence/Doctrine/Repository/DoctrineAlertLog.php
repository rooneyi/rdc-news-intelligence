<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence\Doctrine\Repository;

use App\Domain\Veille\AlertLog;
use App\Infrastructure\Persistence\Doctrine\Entity\AlertEntity;
use Doctrine\ORM\EntityManagerInterface;

final class DoctrineAlertLog implements AlertLog
{
    public function __construct(private readonly EntityManagerInterface $em)
    {
    }

    public function record(int $ruleId, int $articleId, string $status, ?string $error = null): void
    {
        $e = new AlertEntity();
        $e->ruleId = $ruleId;
        $e->articleId = $articleId;
        $e->status = $status;
        $e->error = null === $error ? null : mb_substr($error, 0, 500);
        $this->em->persist($e);
        $this->em->flush();
    }

    public function exists(int $ruleId, int $articleId): bool
    {
        return null !== $this->em->getRepository(AlertEntity::class)->findOneBy(['ruleId' => $ruleId, 'articleId' => $articleId]);
    }

    public function countSince(int $ruleId, \DateTimeImmutable $since): int
    {
        return (int) $this->em->createQueryBuilder()
            ->select('COUNT(a.id)')
            ->from(AlertEntity::class, 'a')
            ->where('a.ruleId = :r')->andWhere('a.createdAt >= :s')->andWhere("a.status = 'sent'")
            ->setParameter('r', $ruleId)->setParameter('s', $since)
            ->getQuery()->getSingleScalarResult();
    }

    public function latest(int $limit = 50): array
    {
        $rows = $this->em->getConnection()->fetchAllAssociative(
            'SELECT al.id, al.rule_id, al.article_id, al.status, al.error, al.created_at, a.title, a.link, w.name AS rule_name
             FROM alerts al
             LEFT JOIN articles a ON a.id = al.article_id
             LEFT JOIN watch_rules w ON w.id = al.rule_id
             ORDER BY al.created_at DESC LIMIT '.max(1, min(200, $limit)),
        );

        return array_map(static fn (array $r): array => [
            'id' => (int) $r['id'],
            'ruleId' => (int) $r['rule_id'],
            'ruleName' => $r['rule_name'],
            'articleId' => (int) $r['article_id'],
            'title' => $r['title'],
            'url' => $r['link'],
            'status' => $r['status'],
            'error' => $r['error'],
            'createdAt' => $r['created_at'],
        ], $rows);
    }
}
