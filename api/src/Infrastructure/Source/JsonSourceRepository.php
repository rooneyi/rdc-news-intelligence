<?php

declare(strict_types=1);

namespace App\Infrastructure\Source;

use App\Domain\Rdc\RdcCatalog;
use App\Domain\Source\Source;
use App\Domain\Source\SourceRepository;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

final class JsonSourceRepository implements SourceRepository
{
    /** @var list<Source>|null */
    private ?array $cache = null;

    public function __construct(
        #[Autowire('%kernel.project_dir%/config/crawler/sources.json')]
        private readonly string $catalogPath,
    ) {
    }

    public function allEnabled(): array
    {
        return array_values(array_filter($this->all(), static fn (Source $s): bool => $s->isEnabled()));
    }

    public function findById(string $id): ?Source
    {
        foreach ($this->all() as $source) {
            if ($source->id() === $id) {
                return $source;
            }
        }

        return null;
    }

    public function countEnabled(): int
    {
        return count($this->allEnabled());
    }

    /** @return list<Source> */
    public function all(): array
    {
        if (null !== $this->cache) {
            return $this->cache;
        }

        if (!is_file($this->catalogPath)) {
            return $this->cache = [];
        }

        $raw = json_decode((string) file_get_contents($this->catalogPath), true);
        if (!is_array($raw)) {
            return $this->cache = [];
        }

        $sources = [];
        $sections = $raw['sources'] ?? [];
        if (!is_array($sections)) {
            return $this->cache = [];
        }

        foreach (['auto', 'html', 'wordpress', 'rss'] as $type) {
            $items = $sections[$type] ?? [];
            if (!is_array($items)) {
                continue;
            }
            foreach ($items as $item) {
                if (!is_array($item)) {
                    continue;
                }
                $id = trim((string) ($item['sourceId'] ?? ''));
                $url = trim((string) ($item['url'] ?? $item['feedUrl'] ?? ''));
                if ('' === $id || '' === $url) {
                    continue;
                }
                $coverageRaw = (string) ($item['coverage'] ?? 'national');
                $coverage = 'national' === $coverageRaw ? [] : RdcCatalog::provinces($coverageRaw);
                $feedUrl = isset($item['feedUrl']) && is_string($item['feedUrl']) && '' !== trim($item['feedUrl'])
                    ? trim($item['feedUrl'])
                    : ('rss' === $type ? $url : null);
                $sources[] = new Source(
                    $id,
                    (string) ($item['name'] ?? $id),
                    $type,
                    $url,
                    (string) ($item['sourceLang'] ?? 'fr'),
                    (bool) ($item['enabled'] ?? true),
                    (string) ($item['kind'] ?? 'media'),
                    $coverage,
                    $feedUrl,
                );
            }
        }

        return $this->cache = $sources;
    }
}
