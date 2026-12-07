<?php

declare(strict_types=1);

namespace App\Application\Messaging;

use App\Domain\Article\Article;

/**
 * Verdict en un coup d'œil, pour décider vite : partager ou non.
 *
 * Il est déduit de ce que publient les médias suivis, jamais d'un modèle de langage :
 * - une vérification d'un fact-checker (Congo Check, Balobaki Check) passe avant tout ;
 * - un démenti rapporté par les articles du même fait donne « DÉMENTI » ;
 * - sinon le niveau de recoupement : plusieurs médias dont des fiables → « PROBABLEMENT VRAI »,
 *   plusieurs médias → « PROBABLE, À CONFIRMER », un seul ou rien → « NON CONFIRMÉ ».
 * Une information ancienne qui recircule est signalée comme telle.
 */
final class Verdict
{
    public const FAUX = 'faux';
    public const DEMENTI = 'dementi';
    public const VRAI = 'vrai';
    public const VERIFIE = 'verifie';
    public const PROBABLE = 'probable';
    public const A_CONFIRMER = 'a_confirmer';
    public const ANCIEN = 'ancien';
    public const NON_CONFIRME = 'non_confirme';

    public const ICON = [
        self::FAUX => '❌', self::DEMENTI => '❌', self::VRAI => '✅', self::VERIFIE => '🧾',
        self::PROBABLE => '✅', self::A_CONFIRMER => '🟡', self::ANCIEN => '⏳', self::NON_CONFIRME => '⛔',
    ];

    /** Mots d'un démenti dans le titre ou le chapeau d'un article (français, anglais, swahili). */
    private const DENIAL = '/\b(d[ée]ment(i|is|ie|ies|ent|ait|aient)?|d[ée]mentir|fausse(s)? (information|nouvelle|alerte|rumeur)s?|faux (communiqu[ée]|document|message|bilan)|fake ?news|infox|intox|d[ée]sinformation|rumeurs? (infond[ée]es?|sans fondement)|contrairement aux rumeurs|il n\'en est rien|n\'est pas (mort|d[ée]c[ée]d[ée])|aucun cas (confirm[ée]|de)|denies|denied|debunk(ed)?|hoax|misleading|si kweli|uongo|amekanusha|wamekanusha|anakanusha)\b/iu';

    /** Titre d'un fact-checker qui conclut au faux (« Non, … », « FAUX : … », « … est trompeur »). */
    private const FC_FALSE = '/(^\s*(non|faux|fake|intox|infox)\b|\b(faux|fausse|trompeu(r|se)|infond[ée]e?|sans fondement|d[ée]tourn[ée]e?|sorti(e)? de (son )?contexte|n\'a (jamais|pas)|n\'est pas|n\'existe pas|aucun|aucune|montage|false|misleading)\b)/iu';

    /** Titre d'un fact-checker qui confirme (« Oui, … », « VRAI : … »). */
    private const FC_TRUE = '/(^\s*(oui|vrai|true)\b|\b(c\'est vrai|authentique|bien r[ée]el(le)?)\b)/iu';

    /**
     * @param array<string, mixed> $report résultat de CoverageReport::forClaim
     *
     * @return array{key: string, by?: string, count?: int, strong?: int, date?: \DateTimeImmutable}
     */
    public static function decide(array $report, array $sourceNames = [], ?\DateTimeImmutable $now = null): array
    {
        $now ??= new \DateTimeImmutable();

        foreach ($report['factchecks'] ?? [] as $f) {
            $a = $f['article'];
            $by = $sourceNames[(string) $a->sourceId()] ?? (string) $a->sourceId();
            $title = self::plain($a->title());
            if (1 === preg_match(self::FC_TRUE, $title)) {
                return ['key' => self::VRAI, 'by' => $by];
            }
            if (1 === preg_match(self::FC_FALSE, $title)) {
                return ['key' => self::FAUX, 'by' => $by];
            }

            return ['key' => self::VERIFIE, 'by' => $by];
        }

        $matches = $report['matches'] ?? [];
        if ([] === $matches) {
            return ['key' => self::NON_CONFIRME];
        }
        $weak = true === ($report['weak'] ?? false);

        // Un démenti dans les articles du même fait l'emporte sur le nombre de médias qui en parlent.
        if (!$weak) {
            foreach (array_slice($matches, 0, 3) as $m) {
                if (self::denies($m['article'])) {
                    return ['key' => self::DEMENTI, 'by' => $sourceNames[(string) $m['article']->sourceId()] ?? (string) $m['article']->sourceId()];
                }
            }
        }
        if ($weak) {
            return ['key' => self::NON_CONFIRME];
        }

        $c = $report['confidence'] ?? [];
        $level = (string) ($c['level'] ?? 'source_unique');
        $count = is_array($c['sources'] ?? null) ? count($c['sources']) : 1;
        $latest = max(array_map(static fn (array $m): \DateTimeImmutable => $m['article']->publishedAtDate(), $matches));
        $age = (int) $latest->diff($now)->format('%a');

        if (in_array($level, ['confirme', 'recoupe'], true) && $age > CoverageReport::OLD_AFTER_DAYS) {
            return ['key' => self::ANCIEN, 'date' => $latest, 'count' => $count];
        }

        $strong = (int) ($c['strong'] ?? 0);

        return match (true) {
            'confirme' === $level => ['key' => self::PROBABLE, 'count' => $count, 'strong' => $strong],
            'recoupe' === $level => ['key' => self::A_CONFIRMER, 'count' => $count, 'strong' => $strong],
            // Un seul média, mais reconnu fiable ou institutionnel : probable, en attendant une deuxième source.
            'source_unique' === $level && $strong >= 1 => ['key' => self::A_CONFIRMER, 'count' => 1, 'strong' => $strong],
            default => ['key' => self::NON_CONFIRME, 'count' => 1],
        };
    }

    /** L'article rapporte-t-il un démenti (titre ou début du texte) ? */
    public static function denies(Article $article): bool
    {
        return 1 === preg_match(self::DENIAL, self::plain($article->title().' '.mb_substr($article->content(), 0, 300)));
    }

    private static function plain(string $text): string
    {
        return str_replace(['’', '‘', 'ʼ'], "'", $text);
    }
}
