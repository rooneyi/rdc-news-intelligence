<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence\Doctrine\Entity;

use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Table(name: 'articles')]
#[ORM\UniqueConstraint(name: 'articles_link_uidx', columns: ['link'])]
#[ORM\UniqueConstraint(name: 'articles_hash_uidx', columns: ['hash'])]
#[ORM\Index(name: 'articles_published_ts_idx', columns: ['published_ts'])]
#[ORM\Index(name: 'articles_lang_idx', columns: ['lang'])]
#[ORM\Index(name: 'articles_tone_idx', columns: ['tone'])]
class ArticleEntity
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(type: Types::TEXT)]
    private string $title = '';

    #[ORM\Column(type: Types::TEXT)]
    private string $content = '';

    #[ORM\Column(length: 191, nullable: true)]
    private ?string $sourceId = null;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $link = null;

    #[ORM\Column(length: 64, nullable: true)]
    private ?string $hash = null;

    /** @var list<string>|null */
    #[ORM\Column(type: Types::SIMPLE_ARRAY, nullable: true)]
    private ?array $categories = [];

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $image = null;

    #[ORM\Column(length: 64, nullable: true)]
    private ?string $publishedAt = null;

    #[ORM\Column]
    private \DateTimeImmutable $createdAt;

    /** Date de publication normalisée (tri et filtres de veille) ; à défaut, date de collecte. */
    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $publishedTs = null;

    #[ORM\Column(length: 8, nullable: true)]
    private ?string $lang = null;

    /** Codes province entourés de virgules : ",NK,SK," (filtre LIKE simple et portable). */
    #[ORM\Column(length: 255, nullable: true)]
    private ?string $provinces = null;

    /** Codes thème entourés de virgules : ",securite,sante,". */
    #[ORM\Column(length: 255, nullable: true)]
    private ?string $themes = null;

    #[ORM\Column(length: 16, options: ['default' => 'normal'])]
    private string $sensitivity = 'normal';

    #[ORM\Column(length: 8, nullable: true)]
    private ?string $tone = null;

    #[ORM\Column(nullable: true)]
    private ?float $toneScore = null;

    #[ORM\Column(options: ['default' => false])]
    private bool $enriched = false;

    public function __construct()
    {
        $this->createdAt = new \DateTimeImmutable();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getTitle(): string
    {
        return $this->title;
    }

    public function setTitle(string $title): void
    {
        $this->title = $title;
    }

    public function getContent(): string
    {
        return $this->content;
    }

    public function setContent(string $content): void
    {
        $this->content = $content;
    }

    public function getSourceId(): ?string
    {
        return $this->sourceId;
    }

    public function setSourceId(?string $sourceId): void
    {
        $this->sourceId = $sourceId;
    }

    public function getLink(): ?string
    {
        return $this->link;
    }

    public function setLink(?string $link): void
    {
        $this->link = $link;
    }

    public function getHash(): ?string
    {
        return $this->hash;
    }

    public function setHash(?string $hash): void
    {
        $this->hash = $hash;
    }

    /** @return list<string> */
    public function getCategories(): array
    {
        return $this->categories ?? [];
    }

    /** @param list<string> $categories */
    public function setCategories(array $categories): void
    {
        $this->categories = $categories;
    }

    public function getImage(): ?string
    {
        return $this->image;
    }

    public function setImage(?string $image): void
    {
        $this->image = $image;
    }

    public function getPublishedAt(): ?string
    {
        return $this->publishedAt;
    }

    public function setPublishedAt(?string $publishedAt): void
    {
        $this->publishedAt = $publishedAt;
    }

    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function setCreatedAt(\DateTimeImmutable $createdAt): void
    {
        $this->createdAt = $createdAt;
    }

    public function getPublishedTs(): ?\DateTimeImmutable
    {
        return $this->publishedTs;
    }

    public function setPublishedTs(?\DateTimeImmutable $publishedTs): void
    {
        $this->publishedTs = $publishedTs;
    }

    public function getLang(): ?string
    {
        return $this->lang;
    }

    public function setLang(?string $lang): void
    {
        $this->lang = $lang;
    }

    /** @return list<string> */
    public function getProvinces(): array
    {
        return self::decodeList($this->provinces);
    }

    /** @param list<string> $codes */
    public function setProvinces(array $codes): void
    {
        $this->provinces = self::encodeList($codes);
    }

    /** @return list<string> */
    public function getThemes(): array
    {
        return self::decodeList($this->themes);
    }

    /** @param list<string> $codes */
    public function setThemes(array $codes): void
    {
        $this->themes = self::encodeList($codes);
    }

    public function getSensitivity(): string
    {
        return $this->sensitivity;
    }

    public function setSensitivity(string $sensitivity): void
    {
        $this->sensitivity = $sensitivity;
    }

    public function getTone(): ?string
    {
        return $this->tone;
    }

    public function setTone(?string $tone): void
    {
        $this->tone = $tone;
    }

    public function getToneScore(): ?float
    {
        return $this->toneScore;
    }

    public function setToneScore(?float $toneScore): void
    {
        $this->toneScore = $toneScore;
    }

    public function isEnriched(): bool
    {
        return $this->enriched;
    }

    public function setEnriched(bool $enriched): void
    {
        $this->enriched = $enriched;
    }

    /** @param list<string> $codes */
    private static function encodeList(array $codes): ?string
    {
        return [] === $codes ? null : ','.implode(',', $codes).',';
    }

    /** @return list<string> */
    private static function decodeList(?string $raw): array
    {
        return null === $raw ? [] : array_values(array_filter(explode(',', $raw), static fn ($c) => '' !== $c));
    }
}
