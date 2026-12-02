<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence\Doctrine\Repository;

use App\Domain\Article\Article;
use App\Domain\Article\ArticleHash;
use App\Domain\Article\ArticleRepository;
use App\Infrastructure\Persistence\Doctrine\Entity\ArticleEntity;
use Doctrine\ORM\EntityManagerInterface;

final class DoctrineArticleRepository implements ArticleRepository
{
    public function __construct(private readonly EntityManagerInterface $em)
    {
    }

    public function save(Article $article): Article
    {
        $entity = new ArticleEntity();
        $entity->setTitle($article->title());
        $entity->setContent($article->content());
        $entity->setSourceId($article->sourceId());
        $entity->setLink($article->link());
        $entity->setHash($article->hash()->value);
        $entity->setCategories($article->categories());
        $entity->setImage($article->image());
        $entity->setPublishedAt($article->publishedAt());
        $entity->setCreatedAt($article->createdAt());
        $this->applyContext($entity, $article);
        $entity->setPublishedTs($article->publishedAtDate());

        $this->em->persist($entity);
        $this->em->flush();

        if (null !== $entity->getId()) {
            $article->assignId($entity->getId());
        }

        return $article;
    }

    public function saveIfNew(Article $article): ?Article
    {
        $encode = static fn (array $codes): ?string => [] === $codes ? null : ','.implode(',', $codes).',';
        $id = $this->em->getConnection()->fetchOne(
            'INSERT INTO articles (title, content, source_id, link, hash, categories, image, published_at, created_at,
                published_ts, lang, provinces, themes, sensitivity, enriched)
             VALUES (:title, :content, :source, :link, :hash, :categories, :image, :publishedAt, :createdAt,
                :publishedTs, :lang, :provinces, :themes, :sensitivity, false)
             ON CONFLICT DO NOTHING
             RETURNING id',
            [
                'title' => $article->title(),
                'content' => $article->content(),
                'source' => $article->sourceId(),
                'link' => $article->link(),
                'hash' => $article->hash()->value,
                'categories' => [] === $article->categories() ? null : implode(',', $article->categories()),
                'image' => $article->image(),
                'publishedAt' => $article->publishedAt(),
                'createdAt' => $article->createdAt()->format('Y-m-d H:i:s'),
                'publishedTs' => $article->publishedAtDate()->format('Y-m-d H:i:s'),
                'lang' => $article->lang(),
                'provinces' => $encode($article->provinces()),
                'themes' => $encode($article->themes()),
                'sensitivity' => $article->sensitivity(),
            ],
        );
        if (false === $id || null === $id) {
            return null;
        }
        $article->assignId((int) $id);

        return $article;
    }

    public function updateContext(Article $article): void
    {
        if (null === $article->id()) {
            return;
        }
        $entity = $this->em->find(ArticleEntity::class, $article->id());
        if (null === $entity) {
            return;
        }
        $this->applyContext($entity, $article);
        $entity->setEnriched(true);
        $this->em->flush();
    }

    public function find(int $id): ?Article
    {
        $entity = $this->em->find(ArticleEntity::class, $id);

        return $entity ? $this->toDomain($entity) : null;
    }

    private function applyContext(ArticleEntity $entity, Article $article): void
    {
        $entity->setLang($article->lang());
        $entity->setProvinces($article->provinces());
        $entity->setThemes($article->themes());
        $entity->setSensitivity($article->sensitivity());
        $entity->setTone($article->tone());
        $entity->setToneScore($article->toneScore());
    }

    public function findByHash(ArticleHash $hash): ?Article
    {
        $entity = $this->em->getRepository(ArticleEntity::class)->findOneBy(['hash' => $hash->value]);

        return $entity ? $this->toDomain($entity) : null;
    }

    public function findByLink(string $link): ?Article
    {
        $entity = $this->em->getRepository(ArticleEntity::class)->findOneBy(['link' => $link]);

        return $entity ? $this->toDomain($entity) : null;
    }

    public function sameTitleExists(string $sourceId, string $title): bool
    {
        return false !== $this->em->getConnection()->fetchOne(
            'SELECT 1 FROM articles WHERE source_id = :s AND lower(btrim(title)) = lower(btrim(:t)) LIMIT 1',
            ['s' => $sourceId, 't' => $title],
        );
    }

    public function countAll(): int
    {
        return (int) $this->em->createQueryBuilder()
            ->select('COUNT(a.id)')
            ->from(ArticleEntity::class, 'a')
            ->getQuery()
            ->getSingleScalarResult();
    }

    public function countBySource(): array
    {
        $rows = $this->em->createQueryBuilder()
            ->select('a.sourceId AS sourceId, COUNT(a.id) AS cnt')
            ->from(ArticleEntity::class, 'a')
            ->groupBy('a.sourceId')
            ->getQuery()
            ->getArrayResult();

        $out = [];
        foreach ($rows as $row) {
            $out[] = [
                'sourceId' => (string) ($row['sourceId'] ?? 'unknown'),
                'count' => (int) $row['cnt'],
            ];
        }

        return $out;
    }

    public function toDomain(ArticleEntity $entity): Article
    {
        $article = new Article(
            $entity->getId(),
            $entity->getTitle(),
            $entity->getContent(),
            $entity->getSourceId(),
            $entity->getLink(),
            new ArticleHash($entity->getHash() ?? hash('sha256', $entity->getTitle())),
            $entity->getCategories(),
            $entity->getImage(),
            $entity->getPublishedAt(),
            $entity->getCreatedAt(),
            $entity->getLang(),
            $entity->getProvinces(),
            $entity->getThemes(),
            $entity->getSensitivity(),
            $entity->getTone(),
            $entity->getToneScore(),
        );

        return $article;
    }
}
