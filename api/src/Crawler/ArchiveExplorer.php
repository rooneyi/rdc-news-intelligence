<?php

declare(strict_types=1);

namespace App\Crawler;

use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * Trouve les articles plus anciens d'un site, au-delà des 10 à 50 entrées de son flux RSS :
 * pages suivantes du flux (WordPress : ?paged=2, 3…) et plans du site (sitemaps).
 */
final class ArchiveExplorer
{
    private const USER_AGENT = 'RDC-News-Intelligence-Crawler/1.1 (+veille medias RDC)';

    /** Sous-plans les plus utiles d'un index de sitemaps (articles plutôt que pages, auteurs ou images). */
    private const MAX_CHILD_SITEMAPS = 6;

    public function __construct(private readonly HttpClientInterface $httpClient)
    {
    }

    /** URL de la page $page d'un flux paginé (convention WordPress, ignorée sans dommage ailleurs). */
    public static function pagedFeedUrl(string $feedUrl, int $page): string
    {
        return $feedUrl.(str_contains($feedUrl, '?') ? '&' : '?').'paged='.$page;
    }

    /**
     * Liens d'articles listés dans les sitemaps du site, les plus récents d'abord.
     *
     * @return list<string>
     */
    public function sitemapLinks(string $siteUrl, int $max = 500, int $maxChildren = self::MAX_CHILD_SITEMAPS): array
    {
        $origin = self::origin($siteUrl);
        if (null === $origin) {
            return [];
        }

        $roots = [];
        $robots = $this->fetch($origin.'/robots.txt', 'text/plain');
        if (null !== $robots && preg_match_all('/^\s*sitemap:\s*(\S+)/mi', $robots, $m)) {
            $roots = array_values(array_unique($m[1]));
        }
        $guessed = [] === $roots;
        if ($guessed) {
            $roots = [$origin.'/sitemap_index.xml', $origin.'/wp-sitemap.xml', $origin.'/sitemap.xml', $origin.'/news-sitemap.xml'];
        }

        $host = parse_url($origin, PHP_URL_HOST);
        $entries = [];
        foreach ($roots as $root) {
            foreach ($this->expand($root, 0, $maxChildren) as $url => $lastmod) {
                if (parse_url($url, PHP_URL_HOST) === $host) {
                    $entries[$url] = max($entries[$url] ?? '', $lastmod);
                }
            }
            if (count($entries) >= $max * 2) {
                break;
            }
            if ($guessed && [] !== $entries) {
                // Plans devinés : le premier qui répond suffit.
                break;
            }
        }

        arsort($entries);

        return array_slice(array_keys($entries), 0, $max);
    }

    /**
     * @return array<string, string> url => lastmod (chaîne ISO, vide si inconnue)
     */
    private function expand(string $sitemapUrl, int $depth, int $maxChildren = self::MAX_CHILD_SITEMAPS): array
    {
        $xml = $this->fetch($sitemapUrl, 'application/xml,text/xml');
        if (null === $xml || $depth > 2) {
            return [];
        }

        return self::parseSitemap($xml, function (array $children) use ($depth, $maxChildren): array {
            $out = [];
            foreach ($children as $child) {
                $out += $this->expand($child, $depth + 1, $maxChildren);
            }

            return $out;
        }, $maxChildren);
    }

    /**
     * Analyse un sitemap ; pour un index, choisit les sous-plans d'articles les plus récents
     * et les fait lire par $readChildren.
     *
     * @param callable(list<string>): array<string, string> $readChildren
     *
     * @return array<string, string>
     */
    public static function parseSitemap(string $xml, callable $readChildren, int $maxChildren = self::MAX_CHILD_SITEMAPS): array
    {
        if (!preg_match('/<(sitemapindex|urlset)\b/i', $xml, $kind)) {
            return [];
        }
        preg_match_all('#<(?:\w+:)?(?:sitemap|url)\b[^>]*>(.*?)</(?:\w+:)?(?:sitemap|url)>#is', $xml, $blocks);
        $items = [];
        foreach ($blocks[1] as $block) {
            if (!preg_match('#<(?:\w+:)?loc>\s*(?:<!\[CDATA\[)?\s*(.*?)\s*(?:\]\]>)?\s*</(?:\w+:)?loc>#is', $block, $loc)) {
                continue;
            }
            $url = html_entity_decode(trim($loc[1]), ENT_QUOTES | ENT_XML1);
            $lastmod = preg_match('#<(?:\w+:)?(?:lastmod|publication_date)>\s*(.*?)\s*</#is', $block, $lm) ? trim($lm[1]) : '';
            $items[$url] = $lastmod;
        }

        if ('sitemapindex' !== strtolower($kind[1])) {
            return $items;
        }

        // Index : on garde les plans d'articles (pas de pages, catégories, auteurs, images…), les plus récents.
        $children = array_filter(
            $items,
            static fn (string $lastmod, string $url): bool => !preg_match('#(page|categor|tag|author|auteur|user|image|video|attachment|taxonom|product)[-_s]*#i', basename((string) parse_url($url, PHP_URL_PATH))),
            ARRAY_FILTER_USE_BOTH,
        );
        uksort($children, static function (string $a, string $b) use ($children): int {
            // lastmod décroissant, puis numéro de plan décroissant (post-sitemap12.xml avant post-sitemap3.xml).
            $byDate = strcmp($children[$b], $children[$a]);
            if (0 !== $byDate) {
                return $byDate;
            }
            preg_match('/(\d+)\D*$/', $a, $na);
            preg_match('/(\d+)\D*$/', $b, $nb);

            return ((int) ($nb[1] ?? 0)) <=> ((int) ($na[1] ?? 0));
        });

        return $readChildren(array_slice(array_keys($children), 0, $maxChildren));
    }

    private static function origin(string $url): ?string
    {
        $p = parse_url($url);
        if (!isset($p['scheme'], $p['host'])) {
            return null;
        }

        return $p['scheme'].'://'.$p['host'].(isset($p['port']) ? ':'.$p['port'] : '');
    }

    private function fetch(string $url, string $accept): ?string
    {
        try {
            $response = $this->httpClient->request('GET', $url, [
                'timeout' => 20,
                'max_redirects' => 5,
                'headers' => ['User-Agent' => self::USER_AGENT, 'Accept' => $accept],
            ]);
            if ($response->getStatusCode() >= 400) {
                return null;
            }
            $body = $response->getContent(false);
            // Sitemap compressé servi sans en-tête d'encodage.
            if (str_starts_with($body, "\x1f\x8b")) {
                $body = (string) @gzdecode($body);
            }

            return $body;
        } catch (\Throwable) {
            return null;
        }
    }
}
