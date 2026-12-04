<?php

declare(strict_types=1);

namespace App\Crawler;

/**
 * Filtre ce qui n'est pas un article avant l'enregistrement : pages de rubrique, d'auteur
 * ou de mots-clés, titres de section, textes vides. Chaque rejet a une raison lisible.
 */
final class ArticleQuality
{
    public const MIN_TITLE = 12;
    public const MIN_CONTENT = 80;

    /** Segments d'URL typiques des pages de liste (rubriques, auteurs, tags, pagination). */
    private const LISTING_PATH = '#/(category|categorie|categories|rubrique|rubriques|tag|tags|author|auteur|auteurs|page|section|sections|topics?|theme|emissions?(-\d+)?)(/|$)|/s-\d+/?$|/page/\d+/?$|/page\.php$|^/(annonces?|publireportages?)[-/]|/podcasts?/|/vid(e|%c3%a9|é)os?/|^/articles(-[\w-]+)?\.html$#i';

    /** Sources généralistes (actualité mondiale ou africaine) : on ne garde que ce qui touche la RDC. */
    public const GENERALIST_KINDS = ['international', 'onu'];

    /** Mots qui situent un texte en RDC (repliés, sans accents), en plus des provinces et chefs-lieux. */
    private const RDC_WORDS = [
        'rdc', 'drc', 'congo', 'congolais', 'congolaise', 'congolese', 'kongo', 'kinshasa', 'goma', 'bukavu', 'beni',
        'butembo', 'uvira', 'bunia', 'lubumbashi', 'kolwezi', 'kisangani', 'kananga', 'mbuji', 'kindu', 'kalemie',
        'masisi', 'rutshuru', 'walikale', 'lubero', 'djugu', 'irumu', 'mambasa', 'fizi', 'kalehe', 'minembwe',
        'm23', 'fardc', 'monusco', 'codeco', 'wazalendo', 'tshisekedi', 'kabila', 'katumbi', 'fayulu', 'suminwa',
    ];

    /** Le texte parle-t-il de la RDC ? (titre + début du texte ; mots entiers) */
    public static function aboutRdc(string $title, string $content): bool
    {
        $text = ' '.preg_replace('/[^a-z0-9]+/', ' ', \App\Domain\Rdc\RdcCatalog::fold($title.' '.mb_substr($content, 0, 4000))).' ';
        foreach (self::RDC_WORDS as $w) {
            if (str_contains($text, ' '.$w.' ')) {
                return true;
            }
        }
        foreach (\App\Domain\Rdc\RdcCatalog::PROVINCES as $p) {
            foreach ([$p['name'], $p['capital']] as $name) {
                $n = trim((string) preg_replace('/[^a-z0-9]+/', ' ', \App\Domain\Rdc\RdcCatalog::fold($name)));
                if ('' !== $n && str_contains($text, ' '.$n.' ')) {
                    return true;
                }
            }
        }

        return false;
    }

    /** Rejet propre aux sources généralistes : article hors RDC. */
    public static function rejectForSource(string $kind, string $title, string $content): ?string
    {
        return in_array($kind, self::GENERALIST_KINDS, true) && !self::aboutRdc($title, $content) ? 'hors_rdc' : null;
    }

    public static function reject(string $title, string $content, ?string $link): ?string
    {
        $title = trim($title);
        if (mb_strlen($title) < self::MIN_TITLE) {
            return 'titre_trop_court';
        }
        $words = preg_split('/\s+/u', $title) ?: [];
        if (count($words) <= 4 && mb_strtoupper($title) === $title && preg_match('/\p{L}/u', $title)) {
            return 'titre_de_rubrique';
        }
        if (null !== $link) {
            $path = (string) parse_url($link, PHP_URL_PATH);
            if ('' === trim($path, '/')) {
                return 'page_d_accueil';
            }
            // Pages générées par le pare-feu Cloudflare pour piéger les robots (texte hors sujet).
            if (str_starts_with($path, '/cdn-cgi/')) {
                return 'page_anti_robot';
            }
            if (preg_match(self::LISTING_PATH, $path)) {
                return 'page_de_liste';
            }
        }
        if (mb_strlen(trim(strip_tags($content))) < self::MIN_CONTENT) {
            return 'texte_trop_court';
        }

        return null;
    }
}
