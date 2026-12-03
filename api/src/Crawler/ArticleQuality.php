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
