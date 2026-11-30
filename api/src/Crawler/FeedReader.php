<?php

declare(strict_types=1);

namespace App\Crawler;

use Symfony\Component\DomCrawler\Crawler;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * Lecture des flux RSS 2.0 / Atom et découverte automatique du flux d'un site.
 *
 * La plupart des médias congolais tournent sous WordPress (/feed). Lire le flux plutôt
 * que la page d'accueil donne des dates fiables et consomme beaucoup moins de données.
 */
final class FeedReader
{
    private const CANDIDATE_PATHS = ['/feed/', '/feed', '/rss', '/rss.xml', '/feed.xml', '/atom.xml', '/index.xml'];

    public function __construct(private readonly HttpClientInterface $httpClient)
    {
    }

    /**
     * Cherche l'URL du flux : balise <link rel="alternate">, puis chemins usuels.
     */
    public function discover(string $siteUrl): ?string
    {
        $html = $this->fetch($siteUrl, 'text/html,application/xhtml+xml');
        if (null !== $html) {
            if ($this->looksLikeFeed($html)) {
                return $siteUrl;
            }
            try {
                $crawler = new Crawler($html, $siteUrl);
                $links = $crawler->filter('link[rel="alternate"][type="application/rss+xml"], link[rel="alternate"][type="application/atom+xml"]');
                foreach ($links as $node) {
                    $href = $node->attributes?->getNamedItem('href')?->nodeValue;
                    if (is_string($href) && '' !== trim($href)) {
                        $abs = $this->absolutize($siteUrl, trim($href));
                        // Éviter les flux de commentaires WordPress.
                        if (null !== $abs && !str_contains($abs, '/comments/')) {
                            return $abs;
                        }
                    }
                }
            } catch (\Throwable) {
                // HTML invalide : on tente les chemins usuels.
            }
        }

        $parts = parse_url($siteUrl);
        if (!is_array($parts) || !isset($parts['scheme'], $parts['host'])) {
            return null;
        }
        $origin = $parts['scheme'].'://'.$parts['host'].(isset($parts['port']) ? ':'.$parts['port'] : '');
        foreach (self::CANDIDATE_PATHS as $path) {
            $body = $this->fetch($origin.$path, 'application/rss+xml,application/atom+xml,application/xml,text/xml');
            if (null !== $body && $this->looksLikeFeed($body)) {
                return $origin.$path;
            }
        }

        return null;
    }

    /**
     * @return list<array{title: string, link: string, summary: string, publishedAt: ?string, image: ?string}>
     */
    public function read(string $feedUrl, int $limit = 20): array
    {
        $xml = $this->fetch($feedUrl, 'application/rss+xml,application/atom+xml,application/xml,text/xml');
        if (null === $xml) {
            return [];
        }

        return $this->parse($xml, $limit);
    }

    /**
     * @return list<array{title: string, link: string, summary: string, publishedAt: ?string, image: ?string}>
     */
    public function parse(string $xml, int $limit = 20): array
    {
        $previous = libxml_use_internal_errors(true);
        try {
            $doc = simplexml_load_string($xml, \SimpleXMLElement::class, LIBXML_NOCDATA | LIBXML_NONET);
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previous);
        }
        if (false === $doc) {
            return [];
        }

        $items = [];
        $namespaces = $doc->getNamespaces(true);

        // RSS 2.0
        if (isset($doc->channel->item)) {
            foreach ($doc->channel->item as $item) {
                $link = trim((string) $item->link);
                if ('' === $link && isset($item->guid)) {
                    $link = trim((string) $item->guid);
                }
                $summary = (string) $item->description;
                if (isset($namespaces['content'])) {
                    $encoded = (string) $item->children($namespaces['content'])->encoded;
                    if (mb_strlen($encoded) > mb_strlen($summary)) {
                        $summary = $encoded;
                    }
                }
                $image = null;
                if (isset($item->enclosure) && str_starts_with((string) $item->enclosure['type'], 'image')) {
                    $image = (string) $item->enclosure['url'];
                } elseif (isset($namespaces['media'])) {
                    $media = $item->children($namespaces['media']);
                    if (isset($media->content)) {
                        $image = (string) $media->content->attributes()['url'] ?: null;
                    } elseif (isset($media->thumbnail)) {
                        $image = (string) $media->thumbnail->attributes()['url'] ?: null;
                    }
                }
                $date = (string) $item->pubDate;
                if ('' === $date && isset($namespaces['dc'])) {
                    $date = (string) $item->children($namespaces['dc'])->date;
                }
                $this->push($items, (string) $item->title, $link, $summary, $date, $image);
                if (count($items) >= $limit) {
                    break;
                }
            }

            return $items;
        }

        // Atom
        if (isset($doc->entry)) {
            foreach ($doc->entry as $entry) {
                $link = '';
                foreach ($entry->link as $l) {
                    $rel = (string) $l['rel'];
                    if ('' === $rel || 'alternate' === $rel) {
                        $link = (string) $l['href'];
                        break;
                    }
                }
                $summary = (string) ($entry->content ?? '') ?: (string) ($entry->summary ?? '');
                $date = (string) ($entry->published ?? '') ?: (string) ($entry->updated ?? '');
                $this->push($items, (string) $entry->title, $link, $summary, $date, null);
                if (count($items) >= $limit) {
                    break;
                }
            }
        }

        return $items;
    }

    /**
     * @param list<array{title: string, link: string, summary: string, publishedAt: ?string, image: ?string}> $items
     */
    private function push(array &$items, string $title, string $link, string $summary, string $date, ?string $image): void
    {
        $title = trim(html_entity_decode(strip_tags($title), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
        $link = trim($link);
        if ('' === $title || !preg_match('#^https?://#i', $link)) {
            return;
        }
        $text = trim((string) preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags($summary), ENT_QUOTES | ENT_HTML5, 'UTF-8')));
        $items[] = [
            'title' => $title,
            'link' => $link,
            'summary' => $text,
            'publishedAt' => self::normalizeDate($date),
            'image' => $image ?: null,
        ];
    }

    public static function normalizeDate(?string $raw): ?string
    {
        $raw = trim((string) $raw);
        if ('' === $raw) {
            return null;
        }
        // Une date doit contenir une année : écarte les durées (« PT2M33S ») et autres valeurs parasites.
        if (!preg_match('/(19|20)\d{2}/', $raw)) {
            return null;
        }
        // Le jour de semaine (« Thu, ») est souvent faux dans les flux : PHP décalerait alors la date.
        $raw = (string) preg_replace('/^[A-Za-zéû]{2,9}\.?,\s*/u', '', $raw);
        try {
            $date = (new \DateTimeImmutable($raw))->setTimezone(new \DateTimeZone('UTC'));
        } catch (\Throwable) {
            return null;
        }
        // Hors plage plausible : date absente plutôt que fausse.
        if ($date < new \DateTimeImmutable('1990-01-01') || $date > new \DateTimeImmutable('+2 days')) {
            return null;
        }

        return $date->format(\DateTimeInterface::ATOM);
    }

    private function looksLikeFeed(string $body): bool
    {
        $head = ltrim(substr($body, 0, 600));

        return (bool) preg_match('/<(rss|feed|rdf:RDF)[\s>]/i', $head);
    }

    private function fetch(string $url, string $accept): ?string
    {
        try {
            $response = $this->httpClient->request('GET', $url, [
                'timeout' => 20,
                'max_redirects' => 5,
                'headers' => [
                    'User-Agent' => 'RDC-News-Intelligence-Crawler/1.1 (+veille medias RDC)',
                    'Accept' => $accept,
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

    private function absolutize(string $base, string $href): ?string
    {
        if (preg_match('#^https?://#i', $href)) {
            return $href;
        }
        $parts = parse_url($base);
        if (!is_array($parts) || !isset($parts['scheme'], $parts['host'])) {
            return null;
        }
        if (str_starts_with($href, '//')) {
            return $parts['scheme'].':'.$href;
        }

        $origin = $parts['scheme'].'://'.$parts['host'].(isset($parts['port']) ? ':'.$parts['port'] : '');
        if (str_starts_with($href, '/')) {
            return $origin.$href;
        }
        $dir = rtrim(dirname($parts['path'] ?? '/'), '/');

        return $origin.('' === $dir || '.' === $dir ? '' : $dir).'/'.$href;
    }
}
