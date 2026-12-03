<?php

declare(strict_types=1);

namespace App\Application\Messaging;

use App\Application\Veille\StoryMatcher;
use App\Domain\Article\Article;
use App\Domain\Rdc\RdcCatalog;

/**
 * Un article « sert » une rumeur seulement s'il parle du même fait, pas d'un sujet voisin.
 *
 * Inspiré du claim matching (Kazemi et al., ACL 2021 ; Shaar et al., ACL 2020) : la proximité de sens
 * ne suffit pas, deux messages ne se répondent que si une même vérification peut les servir. Ici :
 * même lieu, mêmes chiffres, au moins un mot de fond en commun (même langue), sinon on s'abstient,
 * comme l'étiquette NOT ENOUGH INFO de FEVER (Thorne et al., 2018), plutôt que de citer un article voisin.
 */
final class ClaimMatcher
{
    /** Plancher de sens : en dessous, l'article n'est même pas examiné. */
    public const FLOOR = 0.58;
    /** Entre deux langues, les mots ne peuvent pas se comparer : on exige plus de sens. */
    public const CROSS_LINGUAL = 0.64;
    /** Très proche : quasi-paraphrase, les mots communs ne sont plus exigés. */
    public const PARAPHRASE = 0.82;
    /** Longueur du chapeau examiné, après le titre. */
    public const LEAD = 800;

    /**
     * Événements graves sur une personne : si le message en annonce un, l'article doit annoncer le même
     * (« Fayulu est mort » n'est pas servi par « Fayulu réclame justice après la mort de … » sur un autre).
     * Racines repliées (sans accents), cherchées au début des mots.
     */
    private const EVENTS = [
        'mort' => ['mort', 'decede', 'deces', 'tue', 'tues', 'assassin', 'abattu', 'died', 'dead', 'killed', 'amefariki', 'kufa', 'ameuawa'],
        'arrestation' => ['arret', 'arrestation', 'interpell', 'detenu', 'detention', 'incarcer', 'emprisonn', 'arrested', 'kamatwa', 'amekamatwa'],
        'renvoi' => ['demission', 'demissionn', 'limog', 'revoqu', 'revocation', 'congedi', 'destitu', 'suspendu', 'suspension', 'resign', 'fired', 'sacked'],
        'fuite' => ['fui', 'fuite', 'exil', 'fled', 'amekimbia'],
        'sante' => ['hospitalis', 'malade', 'maladie', 'hospital', 'mgonjwa'],
        'candidature' => ['candidat', 'candidature'],
    ];

    /** @return list<string> classes d'événements graves présentes dans un texte */
    public static function events(string $text): array
    {
        $words = preg_split('/[^a-z0-9]+/', RdcCatalog::fold($text)) ?: [];
        $found = [];
        foreach (self::EVENTS as $class => $stems) {
            foreach ($words as $w) {
                foreach ($stems as $stem) {
                    if ('' !== $w && str_starts_with($w, $stem) && (mb_strlen($stem) >= 4 || $w === $stem || mb_strlen($w) <= mb_strlen($stem) + 2)) {
                        $found[$class] = true;
                        continue 3;
                    }
                }
            }
        }

        return array_keys($found);
    }

    /** Mots de question ou de rumeur, sans valeur pour dire de quoi parle le message. */
    private const NOISE = [
        'vrai', 'faux', 'verifier', 'verifie', 'confirme', 'confirmer', 'quelquun', 'rumeur', 'info', 'information',
        'message', 'transfere', 'circule', 'partagez', 'partager', 'urgent', 'demain', 'aujourdhui', 'hier', 'maintenant',
        'gouvernement', 'personne', 'personnes', 'gens', 'chaque', 'tout', 'tous', 'true', 'fake', 'news', 'kweli',
        'uongo', 'habari', 'leo', 'kesho', 'jana', 'tena', 'sasa', 'bato', 'balobi', 'lelo', 'lobi',
    ];

    /**
     * Raison du refus, ou null si l'article peut servir la rumeur.
     *
     * @param list<string> $claimPlaces    lieux reconnus dans le message (libellés du gazetteer)
     * @param list<string> $claimProvinces codes province du message
     */
    public static function reject(string $claim, ?string $claimLang, array $claimPlaces, array $claimProvinces, Article $article, float $similarity, bool $checkWords = true): ?string
    {
        if ($similarity < self::FLOOR) {
            return 'sens trop éloigné';
        }
        // Titre et chapeau : un lieu ou un mot cité en passant plus bas ne fait pas le sujet de l'article.
        $lead = $article->title()."\n".mb_substr($article->content(), 0, self::LEAD);
        $text = RdcCatalog::fold($lead);

        // 1) Le même endroit : un fait à Goma ne répond pas à une rumeur sur Bunia. Chaque ville citée doit
        //    se retrouver ; une province nommée (« Ebola en Ituri ») couvre les articles de cette province.
        foreach ($claimPlaces as $p) {
            if (str_contains($text, RdcCatalog::fold($p))) {
                continue;
            }
            $province = null;
            foreach (RdcCatalog::PROVINCES as $code => $prov) {
                if (RdcCatalog::fold($p) === RdcCatalog::fold($prov['name'])) {
                    $province = $code;
                }
            }
            if (null === $province || !in_array($province, $article->provinces(), true)) {
                return 'autre lieu';
            }
        }

        // 2) Les mêmes chiffres : « 500 dollars » doit se retrouver dans l'article, même quand le reste est identique.
        $digits = static fn (string $s): string => (string) preg_replace('/(?<=\d)[\s.\x{00A0}\x{202F}](?=\d{3}\b)/u', '', $s);
        $articleText = $digits($article->title()."\n".mb_substr($article->content(), 0, 6000));
        foreach (self::numbers($claim) as $n) {
            if (!preg_match('/(?<!\d)'.$n.'(?!\d)/', $articleText)) {
                return 'chiffre absent ('.$n.')';
            }
        }

        // 3) Le même événement grave : mort, arrestation, renvoi, fuite, hospitalisation, candidature.
        $claimEvents = self::events($claim);
        if ([] !== $claimEvents && [] === array_intersect($claimEvents, self::events($lead))) {
            return 'autre événement';
        }

        // 4) Au moins un mot de fond commun (hors lieux et mots de question), quand les langues sont les mêmes.
        unset($claimProvinces);
        $sameLang = null === $claimLang || null === $article->lang() || $claimLang === $article->lang();
        if (!$sameLang) {
            return $similarity >= self::CROSS_LINGUAL ? null : 'autre langue, sens trop éloigné';
        }
        if ($checkWords && $similarity < self::PARAPHRASE) {
            $placeWords = [];
            foreach ($claimPlaces as $p) {
                foreach (StoryMatcher::tokens($p) as $w) {
                    $placeWords[(string) $w] = true;
                }
            }
            $words = array_values(array_filter(array_map('strval', StoryMatcher::tokens($claim)), static fn (string $w): bool => !isset($placeWords[$w]) && !in_array($w, self::NOISE, true) && !preg_match('/^\d+$/', $w)));
            if ([] !== $words) {
                $articleWords = array_map('strval', StoryMatcher::tokens($lead));
                // Racine grossière : les 6 premières lettres (« étudiant » ≈ « étudiants », « parlement » ≠ « parlé »).
                $shared = array_filter($words, static function (string $w) use ($articleWords): bool {
                    $stem = mb_substr($w, 0, 6);
                    foreach ($articleWords as $aw) {
                        if (str_starts_with($aw, $stem)) {
                            return true;
                        }
                    }

                    return false;
                });
                // Message de trois mots de fond ou plus : deux doivent se retrouver (« Tshisekedi » seul ne suffit pas).
                if (count($shared) < (count($words) >= 3 ? 2 : 1)) {
                    return [] === $shared ? 'aucun mot de fond commun' : 'trop peu de mots communs';
                }
            }
        }

        return null;
    }

    /**
     * Le titre de l'article reprend-il le lieu et tous les mots de fond du message ? Sans relecture par
     * le modèle, c'est ce qui permet de dire « même fait » plutôt que « sujet proche ».
     *
     * @param list<string> $claimPlaces
     */
    public static function anchoredInTitle(string $claim, array $claimPlaces, Article $article): bool
    {
        if ([] === $claimPlaces) {
            return false;
        }
        $title = RdcCatalog::fold($article->title());
        $placeWords = [];
        $placeFound = false;
        foreach ($claimPlaces as $p) {
            $placeFound = $placeFound || str_contains($title, RdcCatalog::fold($p));
            foreach (StoryMatcher::tokens($p) as $w) {
                $placeWords[(string) $w] = true;
            }
        }
        if (!$placeFound) {
            return false;
        }
        $titleWords = array_map('strval', StoryMatcher::tokens($article->title()));
        $words = array_filter(array_map('strval', StoryMatcher::tokens($claim)), static fn (string $w): bool => !isset($placeWords[$w]) && !in_array($w, self::NOISE, true) && !preg_match('/^\d+$/', $w));
        foreach ($words as $w) {
            $stem = mb_substr($w, 0, 6);
            $hit = false;
            foreach ($titleWords as $tw) {
                if (str_starts_with($tw, $stem)) {
                    $hit = true;
                    break;
                }
            }
            if (!$hit) {
                return false;
            }
        }

        return true;
    }

    /** @return list<string> nombres significatifs du message (montants, bilans, années), sans séparateurs */
    public static function numbers(string $text): array
    {
        $text = (string) preg_replace('/(?<=\d)[\s.\x{00A0}\x{202F}](?=\d{3}\b)/u', '', $text);
        preg_match_all('/(?<![\d\/:])\d{2,}(?![\d\/:])/', $text, $m);

        return array_values(array_unique($m[0]));
    }
}
