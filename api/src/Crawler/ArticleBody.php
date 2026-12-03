<?php

declare(strict_types=1);

namespace App\Crawler;

/**
 * Extrait le corps d'un article d'une page HTML, sans le décor du site.
 *
 * Ordre : 1) « articleBody » des données structurées (JSON-LD), le plus fiable ;
 * 2) le conteneur d'article connu (WordPress, Drupal…) le plus riche, menus, encadrés « à lire aussi »,
 *    bandeaux cookies et pieds de page retirés ;
 * 3) à défaut, le bloc de la page qui réunit le plus de paragraphes.
 * Les phrases de décor connues (copyright, newsletter, cookies YouTube…) sont retirées.
 */
final class ArticleBody
{
    /** Éléments jamais rédactionnels. */
    private const DROP_TAGS = ['script', 'style', 'noscript', 'nav', 'header', 'footer', 'aside', 'form', 'iframe', 'button', 'svg', 'select', 'template'];

    /** Classes ou identifiants de blocs annexes. */
    private const NOISE = '/(^|[\s_-])(related|relateds|similar|sidebar|side-bar|widget|share|sharing|social|comments?|respond|newsletter|subscribe|cookie|consent|gdpr|menu|navbar|breadcrumbs?|tags?|tagcloud|promo|advert|ads?|banner|popular|trending|most-read|recommended|footer|header|author-box|post-navigation|pagination|lire-aussi|a-lire|read-more|more-stories|jp-relatedposts|yarpp)([\s_-]|$)/i';

    /** Conteneurs d'article courants, du plus précis au plus large. */
    private const CONTAINERS = [
        '[itemprop="articleBody"]', '.entry-content', '.td-post-content', '.tdb-block-inner', '.post-content', '.post-body',
        '.article-content', '.article-body', '.article__body', '.article__content', '.content-article', '.single-content',
        '.field--name-body', '.field-name-body', '.node__content', '.story-body', '.t-content__body', '.text-content',
        '.article_ttext', '.article-text', '.article-content-description', '#article-content', '#content-article', 'article',
    ];

    /** Paragraphes de décor à ignorer. */
    private const BOILERPLATE = '/(©|copyright|tous droits réservés|all rights reserved|abonnez-vous|inscrivez-vous|newsletter|'
        .'autoriser les cookies|accepter les cookies|pour afficher ce contenu|poursuivez votre lecture|lire aussi|à lire aussi|'
        .'n\'est pas responsable des contenus|est un média du|visites par jour|suivez-nous|rejoignez notre|'
        .'cliquez ici|téléchargez l\'application|partager sur|share this|sign up for|subscribe to)/iu';

    public static function extract(string $html, string $title = ''): ?string
    {
        $fromLd = self::jsonLdBody($html);
        if (null !== $fromLd && mb_strlen($fromLd) >= 200) {
            return mb_substr($fromLd, 0, 8000);
        }

        $doc = new \DOMDocument();
        $prev = libxml_use_internal_errors(true);
        $ok = $doc->loadHTML('<?xml encoding="utf-8"?>'.$html, LIBXML_NOWARNING | LIBXML_NOERROR | LIBXML_NONET);
        libxml_clear_errors();
        libxml_use_internal_errors($prev);
        if (!$ok) {
            return null;
        }
        $xpath = new \DOMXPath($doc);
        self::clean($xpath);

        $best = null;
        $bestScore = 0.0;
        foreach (self::CONTAINERS as $selector) {
            $texts = [];
            foreach (self::query($xpath, $selector) as $node) {
                // Un bloc imbriqué dans un autre bloc du même type est déjà compté.
                if ($xpath->query('ancestor::*', $node) && self::nestedIn($xpath, $node, $selector)) {
                    continue;
                }
                $text = self::paragraphs($xpath, $node);
                $texts[] = $text;
                $score = self::score($text, $title);
                if ($score > $bestScore) {
                    [$best, $bestScore] = [$text, $score];
                }
            }
            // Article découpé en plusieurs blocs de même classe (chapô + corps) : on les réunit.
            if (count($texts) > 1) {
                $joined = trim(implode("\n", array_filter($texts)));
                $score = self::score($joined, $title);
                if ($score > $bestScore) {
                    [$best, $bestScore] = [$joined, $score];
                }
            }
        }

        if (null === $best || mb_strlen($best) < 200) {
            // Repli : le parent qui regroupe le plus de texte en paragraphes.
            $byParent = [];
            foreach ($xpath->query('//p') ?: [] as $p) {
                $t = self::keep($xpath, $p);
                if (null === $t || !$p->parentNode instanceof \DOMNode) {
                    continue;
                }
                // Clé stable (les objets DOM de PHP sont recréés à chaque accès : pas d'identifiant d'objet).
                $key = (string) $p->parentNode->getNodePath();
                $byParent[$key] = ($byParent[$key] ?? '')."\n".$t;
            }
            foreach ($byParent as $text) {
                $score = self::score(trim($text), $title);
                if ($score > $bestScore) {
                    [$best, $bestScore] = [trim($text), $score];
                }
            }
        }

        return null !== $best && mb_strlen($best) >= 200 ? mb_substr($best, 0, 8000) : null;
    }

    /** Retire d'un texte (résumé de flux, ancien contenu) les lignes de décor connues. */
    public static function cleanText(string $text): string
    {
        $lines = preg_split('/\R/u', $text) ?: [];
        $kept = [];
        foreach ($lines as $l) {
            $t = trim((string) preg_replace('/\s+/u', ' ', str_replace("\u{200e}", '', $l)));
            if ('' === $t || preg_match(self::BOILERPLATE, $t) || (str_contains($t, '{') && str_contains($t, '}') && str_contains($t, ':'))) {
                continue;
            }
            $kept[] = $t;
        }

        return trim(implode("\n", $kept));
    }

    /** Le texte commence-t-il par du décor de site (bandeau, copyright, cookies) ? */
    public static function startsWithBoilerplate(string $text): bool
    {
        return (bool) preg_match(self::BOILERPLATE, mb_substr($text, 0, 160));
    }

    /** Part des mots du titre (≥ 4 lettres) présents dans le texte, de 0 à 1 ; null si le titre est trop court. */
    public static function titleOverlap(string $title, string $text): ?float
    {
        $fold = static fn (string $s): string => mb_strtolower(\Normalizer::normalize($s, \Normalizer::FORM_D) ?: $s);
        $strip = static fn (string $s): string => (string) preg_replace('/\p{Mn}/u', '', $fold($s));
        preg_match_all('/\p{L}{4,}/u', $strip($title), $m);
        $words = array_values(array_unique($m[0]));
        if (count($words) < 3) {
            return null;
        }
        $hay = $strip($text);
        $hits = 0;
        foreach ($words as $w) {
            if (str_contains($hay, mb_substr($w, 0, 6))) {
                ++$hits;
            }
        }

        return $hits / count($words);
    }

    private static function score(string $text, string $title): float
    {
        $len = mb_strlen($text);
        if ($len < 120) {
            return 0.0;
        }
        $overlap = self::titleOverlap($title, mb_substr($text, 0, 3000));

        // Un bloc qui ne parle pas du sujet du titre (liste d'autres titres, encadré) est fortement pénalisé.
        return $len * (null === $overlap ? 1.0 : 0.25 + $overlap);
    }

    private static function paragraphs(\DOMXPath $xpath, \DOMNode $node): string
    {
        $parts = [];
        $nodes = $xpath->query('.//p|.//h2|.//h3|.//blockquote|.//li[not(ancestor::ul[contains(@class,"menu")])]', $node) ?: [];
        foreach ($nodes as $p) {
            // Un <li> ou <h2> ne compte que s'il porte une vraie phrase (pas un lien d'une liste d'articles).
            if (in_array($p->nodeName, ['li', 'h2', 'h3'], true) && ($xpath->query('.//a', $p)?->length ?? 0) > 0) {
                continue;
            }
            if (in_array($p->nodeName, ['li', 'h2', 'h3'], true) && 'p' !== $p->nodeName && $xpath->query('ancestor::p', $p)?->length) {
                continue;
            }
            $t = self::keep($xpath, $p);
            if (null === $t) {
                continue;
            }
            if (!in_array($t, $parts, true)) {
                $parts[] = $t;
            }
        }
        if ([] === $parts) {
            $t = self::line($node->textContent, 200);
            if (null !== $t) {
                $parts[] = $t;
            }
        }

        return trim(implode("\n", $parts));
    }

    /** Texte d'un paragraphe s'il est rédactionnel : ni décor, ni liste de liens, ni ligne de mots-clés. */
    private static function keep(\DOMXPath $xpath, \DOMNode $p): ?string
    {
        $t = self::line($p->textContent);
        if (null === $t) {
            return null;
        }
        // Bloc surtout fait de liens : liste d'autres articles, pas le texte de celui-ci.
        $linked = 0;
        foreach ($xpath->query('.//a', $p) ?: [] as $a) {
            $linked += mb_strlen(trim($a->textContent));
        }
        if ($linked > 0.5 * mb_strlen($t)) {
            return null;
        }
        // Ligne de mots-clés en capitales (« SANTÉ, EBOLA, ITURI… »).
        if (preg_match_all('/\p{Lu}/u', $t) > 0.6 * preg_match_all('/\p{L}/u', $t)) {
            return null;
        }

        return $t;
    }

    private static function line(string $raw, int $min = 40): ?string
    {
        $t = trim((string) preg_replace('/\s+/u', ' ', str_replace("\u{200e}", '', $raw)));
        if (mb_strlen($t) < $min || preg_match(self::BOILERPLATE, $t) || str_contains($t, '{') && str_contains($t, '}')) {
            return null;
        }

        return $t;
    }

    private static function clean(\DOMXPath $xpath): void
    {
        $remove = [];
        foreach (self::DROP_TAGS as $tag) {
            foreach ($xpath->query('//'.$tag) ?: [] as $n) {
                $remove[] = $n;
            }
        }
        foreach ($xpath->query('//*[@class or @id or @role]') ?: [] as $n) {
            if (!$n instanceof \DOMElement || in_array($n->nodeName, ['html', 'body', 'article', 'main'], true)) {
                continue;
            }
            $label = $n->getAttribute('class').' '.$n->getAttribute('id');
            if (preg_match(self::NOISE, $label) || in_array($n->getAttribute('role'), ['navigation', 'complementary', 'banner', 'contentinfo'], true)) {
                $remove[] = $n;
            }
        }
        foreach ($remove as $n) {
            $n->parentNode?->removeChild($n);
        }
    }

    private static function nestedIn(\DOMXPath $xpath, \DOMNode $node, string $selector): bool
    {
        foreach (self::query($xpath, $selector) as $other) {
            if ($other !== $node && $other->getNodePath() !== $node->getNodePath() && str_starts_with((string) $node->getNodePath(), $other->getNodePath().'/')) {
                return true;
            }
        }

        return false;
    }

    /**
     * Titre sans le nom du site ni la rubrique : « Actualité | Titre | mediacongo.net » → « Titre ».
     */
    public static function cleanTitle(string $title, string $url = ''): string
    {
        $title = trim(html_entity_decode($title, ENT_QUOTES | ENT_HTML5));
        $host = strtolower((string) parse_url($url, PHP_URL_HOST));
        $site = preg_replace('/^www\./', '', $host) ?? '';
        $brand = explode('.', $site)[0] ?? '';
        $parts = preg_split('/\s+[|—–]\s+/u', $title) ?: [$title];
        if (count($parts) < 2) {
            return $title;
        }
        $kept = array_values(array_filter($parts, static function (string $p) use ($brand): bool {
            $f = mb_strtolower(trim($p));
            if ('' !== $brand && str_contains(str_replace([' ', '-'], '', $f), $brand)) {
                return false;
            }

            return !in_array($f, ['actualité', 'actualités', 'actualite', 'actualites', 'accueil', 'news', 'home', 'info', 'infos', 'politique', 'sécurité', 'économie', 'société', 'sport', 'sports', 'culture', 'santé'], true);
        }));
        if ([] === $kept) {
            return $title;
        }
        // « Rubrique | Titre | Site » : le premier morceau restant est le titre, sauf s'il est très court.
        foreach ($kept as $k) {
            if (mb_strlen(trim($k)) >= 15) {
                return trim($k);
            }
        }

        return trim($kept[0]);
    }

    /** @return iterable<\DOMNode> */
    private static function query(\DOMXPath $xpath, string $selector): iterable
    {
        if (preg_match('/^\[itemprop="(\w+)"\]$/', $selector, $m)) {
            return $xpath->query(sprintf('//*[@itemprop="%s"]', $m[1])) ?: [];
        }
        if (preg_match('/^\.([\w-]+)$/', $selector, $m)) {
            return $xpath->query(sprintf('//*[contains(concat(" ", normalize-space(@class), " "), " %s ")]', $m[1])) ?: [];
        }
        if (preg_match('/^#([\w-]+)$/', $selector, $m)) {
            return $xpath->query(sprintf('//*[@id="%s"]', $m[1])) ?: [];
        }

        return $xpath->query('//'.$selector) ?: [];
    }

    private static function jsonLdBody(string $html): ?string
    {
        if (!preg_match_all('#<script[^>]+application/ld\+json[^>]*>(.*?)</script>#is', $html, $m)) {
            return null;
        }
        foreach ($m[1] as $json) {
            $data = json_decode(trim($json), true);
            if (!is_array($data)) {
                continue;
            }
            $stack = [$data];
            while ([] !== $stack) {
                $item = array_pop($stack);
                if (!is_array($item)) {
                    continue;
                }
                if (isset($item['articleBody']) && is_string($item['articleBody'])) {
                    $body = trim(html_entity_decode(strip_tags($item['articleBody']), ENT_QUOTES | ENT_HTML5));
                    $body = (string) preg_replace("/[ \t]+/u", ' ', $body);

                    return '' === $body ? null : $body;
                }
                foreach ($item as $v) {
                    if (is_array($v)) {
                        $stack[] = $v;
                    }
                }
            }
        }

        return null;
    }
}
