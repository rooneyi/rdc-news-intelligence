<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence\Doctrine\Repository;

use App\Domain\Veille\WatchRule;
use App\Domain\Veille\WatchRuleRepository;
use App\Infrastructure\Persistence\Doctrine\Entity\WatchRuleEntity;
use Doctrine\ORM\EntityManagerInterface;

final class DoctrineWatchRuleRepository implements WatchRuleRepository
{
    public function __construct(private readonly EntityManagerInterface $em)
    {
    }

    public function save(WatchRule $rule): WatchRule
    {
        $entity = null !== $rule->id() ? $this->em->find(WatchRuleEntity::class, $rule->id()) : null;
        $entity ??= new WatchRuleEntity();
        $entity->name = $rule->name();
        $entity->provinces = self::enc($rule->provinces());
        $entity->themes = self::enc($rule->themes());
        $entity->keywords = [] === $rule->keywords() ? null : implode("\n", $rule->keywords());
        $entity->channel = $rule->channel();
        $entity->target = $rule->target();
        $entity->highOnly = $rule->highOnly();
        $entity->active = $rule->isActive();
        $entity->createdAt = $rule->createdAt();
        $entity->lastTriggeredAt = $rule->lastTriggeredAt();
        $this->em->persist($entity);
        $this->em->flush();
        if (null === $rule->id() && null !== $entity->id) {
            $rule->assignId($entity->id);
        }

        return $rule;
    }

    public function find(int $id): ?WatchRule
    {
        $e = $this->em->find(WatchRuleEntity::class, $id);

        return $e ? $this->toDomain($e) : null;
    }

    public function all(): array
    {
        return array_map($this->toDomain(...), $this->em->getRepository(WatchRuleEntity::class)->findBy([], ['createdAt' => 'DESC']));
    }

    public function active(): array
    {
        return array_map($this->toDomain(...), $this->em->getRepository(WatchRuleEntity::class)->findBy(['active' => true]));
    }

    public function byTarget(string $channel, string $target): array
    {
        return array_map(
            $this->toDomain(...),
            $this->em->getRepository(WatchRuleEntity::class)->findBy(['channel' => $channel, 'target' => $target, 'active' => true]),
        );
    }

    public function delete(int $id): void
    {
        $e = $this->em->find(WatchRuleEntity::class, $id);
        if (null !== $e) {
            $this->em->remove($e);
            $this->em->flush();
        }
    }

    private function toDomain(WatchRuleEntity $e): WatchRule
    {
        return new WatchRule(
            $e->id,
            $e->name,
            self::dec($e->provinces),
            self::dec($e->themes),
            null === $e->keywords ? [] : array_values(array_filter(explode("\n", $e->keywords))),
            $e->channel,
            $e->target,
            $e->highOnly,
            $e->active,
            $e->createdAt,
            $e->lastTriggeredAt,
        );
    }

    /** @param list<string> $l */
    private static function enc(array $l): ?string
    {
        return [] === $l ? null : ','.implode(',', $l).',';
    }

    /** @return list<string> */
    private static function dec(?string $s): array
    {
        return null === $s ? [] : array_values(array_filter(explode(',', $s)));
    }
}
