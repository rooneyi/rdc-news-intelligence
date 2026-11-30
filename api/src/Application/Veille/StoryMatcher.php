<?php

declare(strict_types=1);

namespace App\Application\Veille;

use App\Domain\Article\Article;
use App\Domain\Article\EmbeddingStore;
use App\Domain\Rdc\RdcCatalog;
use App\Domain\Veille\VeilleReadModel;

/**
 * Relie un article aux autres articles qui racontent la même histoire.
 *
 * - « Fil de l'histoire » : articles proches dans le temps (±10 jours) dont le titre partage assez de
 *   mots significatifs (similarité de Jaccard sur les mots de 4 lettres et plus, hors mots vides),
 *   avec un bonus si la province est la même.
 * - « Recoupement » : nombre de sources distinctes dans ce fil. Une information reprise par un seul
 *   média n'est pas fausse pour autant, mais elle n'est pas encore recoupée.
 * - « Même thème » : articles récents de même province et même thème, hors fil de l'histoire.
 *
 * Deux signaux, combinés :
 * - les mots du titre (Jaccard), toujours disponibles ;
 * - le sens du texte (similarité cosinus des embeddings, pgvector) quand les vecteurs existent :
 *   il retrouve le même fait raconté avec d'autres mots, ou dans une autre langue.
 * Seuils réglables ici ; ils se valident avec app:eval (voir docs/EVALUATION.md).
 */
final class StoryMatcher
{
    private const WINDOW_DAYS = 10;
    public const STORY_THRESHOLD = 0.28;
    /** Similarité de sens au-delà de laquelle deux articles racontent le même fait. */
    public const SEMANTIC_THRESHOLD = 0.80;
    /** En dessous, des titres qui se ressemblent ne parlent pas du même fait. */
    public const SEMANTIC_VETO = 0.55;
    private const STOPWORDS = [
        'avec', 'dans', 'pour', 'sans', 'sous', 'vers', 'chez', 'entre', 'contre', 'apres', 'avant', 'depuis', 'pendant',
        'leur', 'leurs', 'cette', 'ces', 'sont', 'etre', 'fait', 'font', 'plus', 'moins', 'tres', 'tout', 'tous', 'toute',
        'selon', 'aussi', 'mais', 'donc', 'alors', 'encore', 'deja', 'dont', 'elle', 'elles', 'nous', 'vous', 'ils',
        'rdc', 'congo', 'republique', 'democratique', 'congolais', 'congolaise', 'kinshasa', 'province', 'ville',
        'nouveau', 'nouvelle', 'nouveaux', 'premier', 'premiere', 'jour', 'jours', 'semaine', 'mois', 'annee',
        'the', 'with', 'from', 'that', 'this', 'have', 'were', 'about', 'after', 'over',
        'kwenye', 'katika', 'kwamba', 'ambao', 'hiyo', 'mpaka', 'kweli', 'kuna', 'habari', 'uongo', 'ukweli',
        'ezali', 'solo', 'lokuta', 'nsango', 'vrai', 'faux', 'estce', 'cest', 'quoi', 'comment', 'pourquoi', 'rumeur',
    ];

    public function __construct(
        private readonly VeilleReadModel $read,
        private readonly ?EmbeddingStore $embeddings = null,
    ) {
    }

    /**
     * @return array{story: list<array{article: Article, score: float}>, related: list<Article>, sources: list<string>}
     */
    public function around(Article $article): array
    {
        $date = $article->publishedAtDate();
        $candidates = $this->read->between(
            $date->modify('-'.self::WINDOW_DAYS.' days'),
            $date->modify('+'.self::WINDOW_DAYS.' days'),
            (int) $article->id(),
            400,
        );
        $mine = self::tokens($article->title());
        $semantic = null !== $this->embeddings && null !== $article->id()
            ? $this->embeddings->similarTo(
                (int) $article->id(),
                $date->modify('-'.self::WINDOW_DAYS.' days'),
                $date->modify('+'.self::WINDOW_DAYS.' days'),
                0.0,
                400,
            )
            : [];

        $story = [];
        $related = [];
        foreach ($candidates as $c) {
            $score = self::jaccard($mine, self::tokens($c->title()));
            if ([] !== array_intersect($article->provinces(), $c->provinces())) {
                $score += 0.08;
            }
            $sim = $semantic[(int) $c->id()] ?? null;
            $sameFact = self::sameFact($score, $sim);
            if (null !== $sim) {
                $score = max($score, $sim);
            }
            if ($sameFact) {
                $story[] = ['article' => $c, 'score' => round(min(1.0, $score), 2)];
            } elseif (
                [] !== array_intersect($article->themes(), $c->themes())
                && ([] === $article->provinces() || [] !== array_intersect($article->provinces(), $c->provinces()))
            ) {
                $related[] = $c;
            }
        }
        usort($story, static fn ($a, $b) => $a['article']->publishedAtDate() <=> $b['article']->publishedAtDate());
        $story = array_slice($story, 0, 15);

        $sources = [];
        foreach (array_merge([$article], array_map(static fn ($s) => $s['article'], $story)) as $a) {
            if (null !== $a->sourceId() && !in_array($a->sourceId(), $sources, true)) {
                $sources[] = $a->sourceId();
            }
        }

        return ['story' => $story, 'related' => array_slice($related, 0, 3), 'sources' => $sources];
    }

    /**
     * Décision « même fait » (réutilisée par l'évaluation, app:eval:run).
     * Le sens tranche quand il est connu : même fait au-delà du seuil, et un titre qui partage
     * seulement un nom de lieu (« Rutshuru : rentrée scolaire ») n'est pas retenu.
     *
     * @param float      $titleScore Jaccard des titres (+ bonus de province)
     * @param float|null $similarity similarité cosinus des embeddings, null si inconnue
     */
    public static function sameFact(float $titleScore, ?float $similarity): bool
    {
        if (null === $similarity) {
            return $titleScore >= self::STORY_THRESHOLD;
        }

        return $similarity >= self::SEMANTIC_THRESHOLD
            || ($titleScore >= self::STORY_THRESHOLD && $similarity >= self::SEMANTIC_VETO);
    }

    /** Score de titre utilisé par sameFact() : Jaccard des mots significatifs + bonus de province commune. */
    public static function titleScore(Article $a, Article $b): float
    {
        $score = self::jaccard(self::tokens($a->title()), self::tokens($b->title()));

        return [] !== array_intersect($a->provinces(), $b->provinces()) ? $score + 0.08 : $score;
    }

    /** @return list<string> */
    public static function tokens(string $text): array
    {
        $words = preg_split('/[^\p{L}\p{N}]+/u', RdcCatalog::fold($text)) ?: [];
        $out = [];
        foreach ($words as $w) {
            $w = str_replace('-', '', $w);
            if (mb_strlen($w) >= 4 && !in_array($w, self::STOPWORDS, true)) {
                $out[$w] = true;
            }
        }

        return array_keys($out);
    }

    /**
     * @param list<string> $a
     * @param list<string> $b
     */
    public static function jaccard(array $a, array $b): float
    {
        if ([] === $a || [] === $b) {
            return 0.0;
        }
        $inter = count(array_intersect($a, $b));

        return $inter / (count($a) + count($b) - $inter);
    }
}
