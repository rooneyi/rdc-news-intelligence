<?php

declare(strict_types=1);

namespace App\Domain\Veille;

use App\Domain\Article\Article;
use App\Domain\Rdc\RdcCatalog;

/**
 * Règle de veille : « préviens-moi quand un article parle de sécurité au Nord-Kivu ».
 *
 * Un article déclenche la règle si TOUS les critères renseignés sont satisfaits :
 * province (au moins une en commun), thème (au moins un en commun), mot-clé (au moins un présent),
 * sensibilité (si « high » est demandé).
 */
final class WatchRule
{
    public const CHANNELS = ['whatsapp', 'telegram', 'webhook'];

    /**
     * @param list<string> $provinces
     * @param list<string> $themes
     * @param list<string> $keywords
     */
    public function __construct(
        private ?int $id,
        private string $name,
        private array $provinces,
        private array $themes,
        private array $keywords,
        private string $channel,
        private string $target,
        private bool $highOnly = false,
        private bool $active = true,
        private ?\DateTimeImmutable $createdAt = null,
        private ?\DateTimeImmutable $lastTriggeredAt = null,
    ) {
        $this->createdAt ??= new \DateTimeImmutable();
    }

    /**
     * @param list<string>|string $provinces
     * @param list<string>|string $themes
     * @param list<string>|string $keywords
     */
    public static function create(
        string $name,
        array|string $provinces,
        array|string $themes,
        array|string $keywords,
        string $channel,
        string $target,
        bool $highOnly = false,
    ): self {
        $name = trim($name);
        $channel = strtolower(trim($channel));
        $target = trim($target);
        if (!in_array($channel, self::CHANNELS, true)) {
            throw new \InvalidArgumentException('Canal inconnu (whatsapp, telegram ou webhook).');
        }
        if ('' === $target) {
            throw new \InvalidArgumentException('Destinataire obligatoire.');
        }
        if ('webhook' === $channel && !preg_match('#^https://#i', $target)) {
            throw new \InvalidArgumentException('Le webhook doit être une URL https.');
        }
        $kw = is_array($keywords) ? $keywords : explode(',', $keywords);
        $kw = array_values(array_filter(array_map(static fn ($k) => trim((string) $k), $kw), static fn ($k) => mb_strlen($k) >= 2));
        $rule = new self(
            null,
            '' === $name ? 'Veille' : mb_substr($name, 0, 120),
            RdcCatalog::provinces($provinces),
            RdcCatalog::themes($themes),
            array_slice($kw, 0, 20),
            $channel,
            $target,
            $highOnly,
        );
        if ([] === $rule->provinces && [] === $rule->themes && [] === $rule->keywords) {
            throw new \InvalidArgumentException('Indiquez au moins une province, un thème ou un mot-clé.');
        }

        return $rule;
    }

    public function matches(Article $article): bool
    {
        if (!$this->active) {
            return false;
        }
        if ($this->highOnly && 'high' !== $article->sensitivity()) {
            return false;
        }
        if ([] !== $this->provinces && [] === array_intersect($this->provinces, $article->provinces())) {
            return false;
        }
        if ([] !== $this->themes && [] === array_intersect($this->themes, $article->themes())) {
            return false;
        }
        if ([] !== $this->keywords) {
            $haystack = RdcCatalog::fold($article->title().' '.$article->content());
            $found = false;
            foreach ($this->keywords as $kw) {
                if (str_contains($haystack, RdcCatalog::fold($kw))) {
                    $found = true;
                    break;
                }
            }
            if (!$found) {
                return false;
            }
        }

        return true;
    }

    public function describe(): string
    {
        $parts = [];
        if ([] !== $this->provinces) {
            $parts[] = implode(', ', array_map(static fn ($c) => RdcCatalog::PROVINCES[$c]['name'], $this->provinces));
        }
        if ([] !== $this->themes) {
            $parts[] = implode(', ', array_map(static fn ($c) => RdcCatalog::THEMES[$c]['label'], $this->themes));
        }
        if ([] !== $this->keywords) {
            $parts[] = '« '.implode(' », « ', $this->keywords).' »';
        }

        return implode(' · ', $parts);
    }

    public function markTriggered(\DateTimeImmutable $at): void
    {
        $this->lastTriggeredAt = $at;
    }

    public function deactivate(): void
    {
        $this->active = false;
    }

    public function id(): ?int
    {
        return $this->id;
    }

    public function assignId(int $id): void
    {
        $this->id = $id;
    }

    public function name(): string
    {
        return $this->name;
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

    /** @return list<string> */
    public function keywords(): array
    {
        return $this->keywords;
    }

    public function channel(): string
    {
        return $this->channel;
    }

    public function target(): string
    {
        return $this->target;
    }

    public function highOnly(): bool
    {
        return $this->highOnly;
    }

    public function isActive(): bool
    {
        return $this->active;
    }

    public function createdAt(): \DateTimeImmutable
    {
        return $this->createdAt ?? new \DateTimeImmutable();
    }

    public function lastTriggeredAt(): ?\DateTimeImmutable
    {
        return $this->lastTriggeredAt;
    }

    /** @return array<string, mixed> */
    public function toArray(bool $maskTarget = true): array
    {
        $target = $this->target;
        if ($maskTarget && in_array($this->channel, ['whatsapp', 'telegram'], true)) {
            // Minimisation : on n'affiche pas le numéro complet dans l'administration.
            $number = explode('@', $target)[0];
            $target = mb_substr($number, 0, 3).'•••'.mb_substr($number, -3);
        }

        return [
            'id' => $this->id,
            'name' => $this->name,
            'description' => $this->describe(),
            'provinces' => $this->provinces,
            'themes' => $this->themes,
            'keywords' => $this->keywords,
            'channel' => $this->channel,
            'target' => $target,
            'highOnly' => $this->highOnly,
            'active' => $this->active,
            'createdAt' => $this->createdAt()->format(\DateTimeInterface::ATOM),
            'lastTriggeredAt' => $this->lastTriggeredAt?->format(\DateTimeInterface::ATOM),
        ];
    }
}
