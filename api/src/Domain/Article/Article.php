<?php

declare(strict_types=1);

namespace App\Domain\Article;

use App\Domain\Shared\CanonicalUrl;

use App\Domain\Rdc\RdcCatalog;

final class Article
{
    /** Ton du texte (lexique du service ML) : il ne mesure ni la vérité ni la gravité des faits. */
    public const TONES = ['negative' => 'Négatif', 'neutral' => 'Neutre', 'positive' => 'Positif'];

    /**
     * @param list<string> $categories
     */
    public function __construct(
        private ?int $id,
        private string $title,
        private string $content,
        private ?string $sourceId,
        private ?string $link,
        private ArticleHash $hash,
        private array $categories,
        private ?string $image,
        private ?string $publishedAt,
        private \DateTimeImmutable $createdAt,
        private ?string $lang = null,
        /** @var list<string> */
        private array $provinces = [],
        /** @var list<string> */
        private array $themes = [],
        private string $sensitivity = 'normal',
        private ?string $tone = null,
        private ?float $toneScore = null,
    ) {
    }

    /**
     * @param list<string> $categories
     */
    public static function create(
        string $title,
        string $content,
        ?string $sourceId,
        ?string $link,
        array $categories = [],
        ?string $image = null,
        ?string $publishedAt = null,
        ?\DateTimeImmutable $createdAt = null,
        ?string $lang = null,
    ): self {
        $title = trim($title);
        $content = trim($content);
        if ('' === $title || '' === $content) {
            throw new \InvalidArgumentException('Titre et contenu obligatoires.');
        }

        $link = null !== $link && '' !== trim($link) ? CanonicalUrl::normalize($link) : null;

        return new self(
            null,
            $title,
            $content,
            $sourceId !== null && '' !== trim($sourceId) ? trim($sourceId) : null,
            $link,
            ArticleHash::fromContent($title, $content, $link),
            array_values(array_filter(array_map('strval', $categories))),
            $image,
            $publishedAt,
            $createdAt ?? new \DateTimeImmutable(),
            $lang,
        );
    }

    /**
     * Applique le contexte RDC calculé par le service ML (langue, provinces, thèmes).
     *
     * @param array<string, mixed> $context
     */
    public function applyContext(array $context): void
    {
        if (isset($context['lang']) && is_string($context['lang']) && '' !== $context['lang']) {
            $this->lang = $context['lang'];
        }
        $this->provinces = RdcCatalog::provinces($context['provinces'] ?? []);
        $this->themes = RdcCatalog::themes($context['themes'] ?? []);
        $this->sensitivity = 'high' === ($context['sensitivity'] ?? null) ? 'high' : 'normal';
        if (isset($context['tone']) && isset(self::TONES[$context['tone']])) {
            $this->tone = $context['tone'];
            $this->toneScore = isset($context['tone_score']) && is_numeric($context['tone_score'])
                ? max(-1.0, min(1.0, (float) $context['tone_score']))
                : null;
        }
    }

    public function lang(): ?string
    {
        return $this->lang;
    }

    /** @return list<string> */
    public function provinces(): array
    {
        return $this->provinces;
    }

    /** @return list<string> */
    public function themes(): array
    {
        return $this->themes;
    }

    /** negative | neutral | positive, null tant que l'article n'est pas enrichi. */
    public function tone(): ?string
    {
        return $this->tone;
    }

    public function toneScore(): ?float
    {
        return $this->toneScore;
    }

    public function sensitivity(): string
    {
        return $this->sensitivity;
    }

    /** Date de publication exploitable pour trier ; à défaut, date de collecte. */
    public function publishedAtDate(): \DateTimeImmutable
    {
        if (null !== $this->publishedAt && '' !== trim($this->publishedAt)) {
            try {
                return new \DateTimeImmutable($this->publishedAt);
            } catch (\Throwable) {
            }
        }

        return $this->createdAt;
    }

    /** @return array<string, mixed> */
    public function toArray(int $excerpt = 280): array
    {
        return [
            'id' => $this->id,
            'title' => $this->title,
            'excerpt' => mb_substr($this->content, 0, $excerpt),
            'sourceId' => $this->sourceId,
            'url' => $this->link,
            'image' => $this->image,
            'publishedAt' => $this->publishedAt,
            'collectedAt' => $this->createdAt->format(\DateTimeInterface::ATOM),
            'lang' => $this->lang,
            'provinces' => $this->provinces,
            'themes' => $this->themes,
            'sensitivity' => $this->sensitivity,
            'tone' => $this->tone,
            'toneScore' => $this->toneScore,
        ];
    }

    public function id(): ?int
    {
        return $this->id;
    }

    public function assignId(int $id): void
    {
        $this->id = $id;
    }

    public function title(): string
    {
        return $this->title;
    }

    public function content(): string
    {
        return $this->content;
    }

    public function sourceId(): ?string
    {
        return $this->sourceId;
    }

    public function link(): ?string
    {
        return $this->link;
    }

    public function hash(): ArticleHash
    {
        return $this->hash;
    }

    /** @return list<string> */
    public function categories(): array
    {
        return $this->categories;
    }

    public function image(): ?string
    {
        return $this->image;
    }

    public function publishedAt(): ?string
    {
        return $this->publishedAt;
    }

    public function createdAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }
}
