<?php

declare(strict_types=1);

namespace App\Domain\Source;

final class Source
{
    /**
     * @param list<string> $coverage codes province couverts, vide = national
     */
    public function __construct(
        private string $id,
        private string $name,
        private string $type,
        private string $url,
        private string $lang = 'fr',
        private bool $enabled = true,
        private string $kind = 'media',
        private array $coverage = [],
        private ?string $feedUrl = null,
    ) {
    }

    public function id(): string
    {
        return $this->id;
    }

    public function name(): string
    {
        return $this->name;
    }

    /** html | wordpress | rss | auto */
    public function type(): string
    {
        return $this->type;
    }

    public function url(): string
    {
        return $this->url;
    }

    public function lang(): string
    {
        return $this->lang;
    }

    public function isEnabled(): bool
    {
        return $this->enabled;
    }

    /** media | media_eco | factcheck | officiel | onu | sante_autorite | international */
    public function kind(): string
    {
        return $this->kind;
    }

    /** @return list<string> */
    public function coverage(): array
    {
        return $this->coverage;
    }

    public function feedUrl(): ?string
    {
        return $this->feedUrl;
    }

    public function isAuthority(): bool
    {
        return in_array($this->kind, ['officiel', 'onu', 'sante_autorite', 'factcheck'], true);
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'type' => $this->type,
            'url' => $this->url,
            'feedUrl' => $this->feedUrl,
            'lang' => $this->lang,
            'kind' => $this->kind,
            'coverage' => [] === $this->coverage ? 'national' : $this->coverage,
            'enabled' => $this->enabled,
        ];
    }
}
