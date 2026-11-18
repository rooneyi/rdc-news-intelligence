<?php

declare(strict_types=1);

namespace App\Crawler;

use Symfony\Component\DomCrawler\Crawler;
use Symfony\Contracts\HttpClient\HttpClientInterface;

final class HtmlArticleExtractor
{
    public function __construct(private readonly HttpClientInterface $httpClient)
    {
    }

    /**
     * @return list<array{title: string, content: string, link: string, image: ?string, publishedAt: ?string}>
     */
    public function extractFromListing(string $listingUrl, int $limit = 10): array
    {
        $html = $this->fetch($listingUrl);
        if (null === $html) {
            return [];
        }

        $crawler = new Crawler($html, $listingUrl);
        $links = [];
        foreach ($crawler->filter('a') as $node) {
            $href = $node->attributes?->getNamedItem('href')?->nodeValue;
            if (!is_string($href) || '' === trim($href)) {
                continue;
            }
            $absolute = $this->absolutize($listingUrl, trim($href));
            if (null === $absolute || isset($links[$absolute])) {
                continue;
            }
            if (!$this->looksLikeArticle($absolute, $listingUrl)) {
                continue;
            }
            $links[$absolute] = true;
            if (count($links) >= $limit * 3) {
                break;
            }
        }

        $articles = [];
        foreach (array_keys($links) as $link) {
            if (count($articles) >= $limit) {
                break;
            }
            $article = $this->extractArticle($link);
            if (null !== $article) {
                $articles[] = $article;
            }
        }

        return $articles;
    }

    /**
     * @return array{title: string, content: string, link: string, image: ?string, publishedAt: ?string}|null
     */
    public function extractArticle(string $url): ?array
    {
        $html = $this->fetch($url);
        if (null === $html) {
            return null;
        }

        $crawler = new Crawler($html, $url);
        $title = $this->meta($crawler, 'og:title')
            ?? $this->firstText($crawler, 'h1')
            ?? $this->firstText($crawler, 'title');
        $description = $this->meta($crawler, 'og:description') ?? $this->meta($crawler, 'description');
        $body = $this->bodyText($crawler);
        // Le corps de l'article prime sur la description Open Graph (souvent une seule phrase).
        $content = (null !== $body && mb_strlen($body) > mb_strlen((string) $description) + 80) ? $body : ($description ?? $body);
        $image = $this->meta($crawler, 'og:image');
        $published = $this->meta($crawler, 'article:published_time')
            ?? $this->meta($crawler, 'datePublished')
            ?? $this->attr($crawler, 'time[datetime]', 'datetime')
            ?? $this->jsonLdDate($crawler)
            ?? $this->meta($crawler, 'og:updated_time');
        $published = FeedReader::normalizeDate($published) ?? $published;

        if (null === $title || null === $content || '' === trim($title) || '' === trim($content)) {
            return null;
        }

        return [
            'title' => trim($title),
            'content' => trim($content),
            'link' => $url,
            'image' => $image,
            'publishedAt' => $published,
        ];
    }

    private function fetch(string $url): ?string
    {
        try {
            $response = $this->httpClient->request('GET', $url, [
                'timeout' => 20,
                'headers' => [
                    'User-Agent' => 'RDC-News-Intelligence-Crawler/1.1 (+veille medias RDC)',
                    'Accept' => 'text/html,application/xhtml+xml',
                ],
            ]);
            if ($response->getStatusCode() >= 400) {
                return null;
            }

            return $response->getContent(false);
        } catch (\Throwable) {
            return null;
        }
    }

    /** Texte des paragraphes du corps (article > main > page), limité à 8 000 caractères. */
    private function bodyText(Crawler $crawler): ?string
    {
        foreach (['article p', '.entry-content p', '.post-content p', '.field-name-body p', 'main p', 'p'] as $selector) {
            try {
                $nodes = $crawler->filter($selector);
            } catch (\Throwable) {
                continue;
            }
            if ($nodes->count() < 2) {
                continue;
            }
            $parts = [];
            foreach ($nodes as $node) {
                $t = trim((string) preg_replace('/\s+/u', ' ', $node->textContent));
                if (mb_strlen($t) >= 40) {
                    $parts[] = $t;
                }
            }
            $text = trim(implode("\n", $parts));
            if (mb_strlen($text) >= 200) {
                return mb_substr($text, 0, 8000);
            }
        }

        return null;
    }

    private function attr(Crawler $crawler, string $selector, string $attribute): ?string
    {
        try {
            $nodes = $crawler->filter($selector);
        } catch (\Throwable) {
            return null;
        }
        if (0 === $nodes->count()) {
            return null;
        }
        $value = $nodes->first()->attr($attribute);

        return is_string($value) && '' !== trim($value) ? trim($value) : null;
    }

    private function jsonLdDate(Crawler $crawler): ?string
    {
        try {
            $nodes = $crawler->filter('script[type="application/ld+json"]');
        } catch (\Throwable) {
            return null;
        }
        foreach ($nodes as $node) {
            if (preg_match('/"datePublished"\s*:\s*"([^"]+)"/', $node->textContent, $m)) {
                return $m[1];
            }
        }

        return null;
    }

    private function meta(Crawler $crawler, string $property): ?string
    {
        $nodes = $crawler->filter(sprintf('meta[property="%s"], meta[name="%s"]', $property, $property));
        if (0 === $nodes->count()) {
            return null;
        }
        $content = $nodes->first()->attr('content');

        return is_string($content) && '' !== trim($content) ? trim($content) : null;
    }

    private function firstText(Crawler $crawler, string $selector): ?string
    {
        $nodes = $crawler->filter($selector);
        if (0 === $nodes->count()) {
            return null;
        }
        $text = trim(preg_replace('/\s+/u', ' ', $nodes->first()->text('')) ?? '');

        return '' === $text ? null : $text;
    }

    private function absolutize(string $base, string $href): ?string
    {
        if (str_starts_with($href, 'javascript:') || str_starts_with($href, 'mailto:') || str_starts_with($href, '#')) {
            return null;
        }
        if (str_starts_with($href, 'http://') || str_starts_with($href, 'https://')) {
            return $href;
        }
        $parts = parse_url($base);
        if (!is_array($parts) || !isset($parts['scheme'], $parts['host'])) {
            return null;
        }
        $origin = $parts['scheme'].'://'.$parts['host'].(isset($parts['port']) ? ':'.$parts['port'] : '');
        if (str_starts_with($href, '//')) {
            return $parts['scheme'].':'.$href;
        }
        if (str_starts_with($href, '/')) {
            return $origin.$href;
        }

        return rtrim($origin.'/'.ltrim(dirname($parts['path'] ?? '/'), '/'), '/').'/'.$href;
    }

    private function looksLikeArticle(string $url, string $listingUrl): bool
    {
        $host = parse_url($url, PHP_URL_HOST);
        $baseHost = parse_url($listingUrl, PHP_URL_HOST);
        if (!is_string($host) || !is_string($baseHost) || $host !== $baseHost) {
            return false;
        }
        $path = (string) parse_url($url, PHP_URL_PATH);
        if (strlen($path) < 8) {
            return false;
        }
        foreach (['/tag/', '/category/', '/author/', '/page/', '/login', '/search'] as $deny) {
            if (str_contains($path, $deny)) {
                return false;
            }
        }

        return (bool) preg_match('#/\d{4}/#', $path)
            || str_contains($path, '.html')
            || substr_count(trim($path, '/'), '/') >= 1;
    }
}
