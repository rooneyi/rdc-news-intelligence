<?php

declare(strict_types=1);

namespace App\Domain\Shared;

/**
 * Forme canonique d'un lien d'article, utilisée comme identité à l'ingestion.
 *
 * Un même article arrive souvent par plusieurs chemins (flux RSS avec paramètres de suivi,
 * partage WhatsApp, http/https, « www. », barre finale) : sans normalisation, il serait
 * enregistré plusieurs fois et fausserait le recoupement entre médias.
 */
final class CanonicalUrl
{
    /** Paramètres de suivi supprimés (préfixes ou noms exacts). */
    private const TRACKING_PREFIXES = ['utm_', 'fbclid', 'gclid', 'igshid', 'mc_', 'amp', 'ref', 'share', 'wt_'];

    public static function normalize(string $url): string
    {
        $url = trim($url);
        $parts = parse_url($url);
        if (false === $parts || !isset($parts['host'])) {
            return $url;
        }

        $scheme = strtolower($parts['scheme'] ?? 'https');
        if ('http' === $scheme) {
            $scheme = 'https';
        }
        $host = strtolower($parts['host']);
        if (str_starts_with($host, 'www.')) {
            $host = substr($host, 4);
        }
        $port = isset($parts['port']) && !in_array((int) $parts['port'], [80, 443], true) ? ':'.$parts['port'] : '';

        $path = $parts['path'] ?? '/';
        $path = preg_replace('#/{2,}#', '/', $path) ?? $path;
        $path = preg_replace('#/(amp|index\.(html?|php))/?$#i', '/', $path) ?? $path;
        // « /index.php/2026/12/01/titre » et « /2026/12/01/titre » : même article (WordPress sans réécriture).
        $path = preg_replace('#^/index\.php(?=/.)#i', '', $path) ?? $path;
        if ('/' !== $path) {
            $path = rtrim($path, '/');
        }

        $query = '';
        if (isset($parts['query']) && '' !== $parts['query']) {
            parse_str($parts['query'], $params);
            $kept = [];
            foreach ($params as $key => $value) {
                $k = strtolower((string) $key);
                $tracking = false;
                foreach (self::TRACKING_PREFIXES as $prefix) {
                    if ($k === $prefix || str_starts_with($k, $prefix)) {
                        $tracking = true;
                        break;
                    }
                }
                if (!$tracking) {
                    $kept[(string) $key] = $value;
                }
            }
            ksort($kept);
            if ([] !== $kept) {
                $query = '?'.http_build_query($kept);
            }
        }

        // Le fragment (#...) ne change jamais le document : il est retiré.
        return $scheme.'://'.$host.$port.$path.$query;
    }
}
