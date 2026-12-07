<?php

declare(strict_types=1);

namespace App\Application\Messaging;

use App\Application\Trust\ConfidenceIndex;
use App\Application\Trust\StorySummaries;
use App\Application\Veille\StoryMatcher;
use App\Domain\Article\Article;
use App\Domain\Article\ArticleRepository;
use App\Domain\Article\EmbeddingStore;
use App\Domain\Port\MlClientInterface;
use App\Domain\Source\SourceRatingRepository;
use App\Domain\Source\SourceRepository;

/**
 * Réponse rapide à « est-ce vrai ? » : quels médias suivis rapportent cette information, à quelle date,
 * et quel est leur niveau de recoupement. Sans modèle de langage (quelques dizaines de millisecondes) :
 * la recherche par le sens trouve les articles proches, le regroupement « même fait » compte les médias,
 * l'indice de confiance décrit la couverture. Le verdict affiché en tête (Verdict) en découle, sans modèle.
 */
final class CoverageReport implements ClaimCoverage
{
    /** Similarité minimale entre le message et un article pour dire qu'il en parle. */
    public const MIN_SIMILARITY = ClaimMatcher::FLOOR;

    /** Sans le modèle, en dessous de ce sens, on n'affirme pas qu'il s'agit du même fait. */
    public const SAME_FACT = 0.75;

    /** Seuil effectif (modifiable seulement par la commande d'évaluation, pour comparer des réglages). */
    public static float $sameFact = self::SAME_FACT;

    /** Au-delà, l'article le plus proche est jugé ancien : la rumeur recycle peut-être une vieille information. */
    public const OLD_AFTER_DAYS = 30;

    public function __construct(
        private readonly MlClientInterface $ml,
        private readonly EmbeddingStore $embeddings,
        private readonly ArticleRepository $articles,
        private readonly StoryMatcher $stories,
        private readonly ConfidenceIndex $confidence,
        private readonly SourceRepository $sources,
        private readonly SourceRatingRepository $ratings,
        private readonly ?StorySummaries $summaries = null,
        #[\Symfony\Component\DependencyInjection\Attribute\Autowire('%env(bool:default:claim_match_model:CLAIM_MATCH_MODEL)%')]
        private readonly bool $modelCheck = true,
    ) {
    }

    /**
     * @return array{matches: list<array{article: Article, similarity: float}>, confidence: ?array<string, mixed>, searched: bool, sourcesTracked: int, storySummary?: ?string}
     */
    public function forClaim(string $claim): array
    {
        $catalog = [];
        foreach ($this->sources->all() as $s) {
            $catalog[$s->id()] = $s;
        }
        $vector = $this->ml->embed(mb_substr($claim, 0, 1500));
        if ([] === $vector) {
            return ['matches' => [], 'confidence' => null, 'searched' => false, 'sourcesTracked' => count($catalog)];
        }

        // Lieux, provinces et langue du message : un article ne le sert que s'il parle du même fait.
        $ctx = $this->ml->enrich($claim, '', true);
        $places = array_values(array_map('strval', (array) ($ctx['places'] ?? [])));
        $provinces = array_values(array_map('strval', (array) ($ctx['provinces'] ?? [])));
        $lang = isset($ctx['lang']) && is_string($ctx['lang']) ? $ctx['lang'] : null;

        // 1re étape (règles dures) : même lieu, mêmes chiffres, sens suffisant. Les mots communs sont notés à part.
        $candidates = [];
        $factchecks = [];
        $rejected = [];
        foreach ($this->embeddings->nearest($vector, [], [], ClaimMatcher::FLOOR, 40) as $id => $sim) {
            $article = $this->articles->find((int) $id);
            if (null === $article) {
                continue;
            }
            $why = ClaimMatcher::reject($claim, $lang, $places, $provinces, $article, $sim, false);
            if (null !== $why) {
                $rejected[] = ['title' => $article->title(), 'similarity' => $sim, 'reason' => $why];
                continue;
            }
            $wordsWhy = ClaimMatcher::reject($claim, $lang, $places, $provinces, $article, $sim, true);
            // Vérification déjà publiée par un fact-checker (Congo Check, Balobaki Check) : montrée à part,
            // jamais comptée comme un média qui « rapporte » le fait (elle le dément souvent).
            if ('factcheck' === ($catalog[(string) $article->sourceId()] ?? null)?->kind()) {
                if (null === $wordsWhy && count($factchecks) < 2) {
                    $factchecks[] = ['article' => $article, 'similarity' => $sim];
                }
                continue;
            }
            // On parcourt les 40 voisins (une vérification peut être plus loin), mais 8 candidats suffisent.
            if (count($candidates) < 8) {
                $candidates[] = ['article' => $article, 'similarity' => $sim, 'words' => $wordsWhy];
            }
        }

        // 2e étape, optionnelle (CLAIM_MATCH_MODEL=1) : le modèle relit les candidats acceptés par les règles
        // et peut en retirer (veto), jamais en ajouter.
        $verifiedBy = 'règles';
        $same = !$this->modelCheck || [] === array_filter($candidates, static fn (array $c): bool => null === $c['words']) ? null : $this->ml->claimMatch($claim, array_map(static fn (array $m): array => [
            'id' => (int) $m['article']->id(),
            'title' => mb_substr($m['article']->title(), 0, 300),
            'text' => mb_substr($m['article']->content(), 0, 400),
        ], array_values(array_filter($candidates, static fn (array $c): bool => null === $c['words']))));
        if (null !== $same) {
            $verifiedBy = 'modèle';
        }
        $matches = [];
        foreach ($candidates as $c) {
            // Le modèle ne peut que retirer un article accepté par les règles, jamais en ajouter (veto).
            $keep = null === $c['words'] && (null === $same || in_array((int) $c['article']->id(), $same, true));
            if ($keep && count($matches) < 6) {
                $matches[] = ['article' => $c['article'], 'similarity' => $c['similarity']];
            } elseif (!$keep) {
                $rejected[] = ['title' => $c['article']->title(), 'similarity' => $c['similarity'], 'reason' => null !== $c['words'] ? (string) $c['words'] : 'autre fait (modèle)'];
            }
        }
        usort($rejected, static fn (array $x, array $y): int => $y['similarity'] <=> $x['similarity']);

        // Sans le modèle : « même fait » seulement si le sens est très proche, ou si le titre reprend le lieu et
        // les mots du message. Sinon « sujet proche ». Et faute de mieux, des articles qui partagent une partie
        // des mots sont montrés comme sujet proche, jamais comme confirmation.
        $weak = false;
        if ([] === $matches) {
            foreach ($candidates as $c) {
                if ('trop peu de mots communs' === $c['words'] && $c['similarity'] >= 0.66 && count($matches) < 3) {
                    $matches[] = ['article' => $c['article'], 'similarity' => $c['similarity']];
                }
            }
            $weak = [] !== $matches;
        } else {
            $weak = $matches[0]['similarity'] < self::$sameFact;
            foreach ($matches as $m) {
                if (ClaimMatcher::anchoredInTitle($claim, $places, $m['article'])) {
                    $weak = false;
                    break;
                }
            }
        }

        if ([] === $matches) {
            return ['matches' => [], 'confidence' => null, 'searched' => true, 'sourcesTracked' => count($catalog), 'rejected' => $rejected, 'verifiedBy' => $verifiedBy, 'factchecks' => $factchecks];
        }

        // Médias qui rapportent le même fait que l'article le plus proche, plus ceux des autres correspondances.
        $around = $this->stories->around($matches[0]['article']);
        $sourceIds = $around['sources'];
        foreach ($matches as $m) {
            if (null !== $m['article']->sourceId()) {
                $sourceIds[] = $m['article']->sourceId();
            }
        }
        $sourceIds = array_filter($sourceIds, static fn ($id): bool => 'factcheck' !== ($catalog[(string) $id] ?? null)?->kind());
        $confidence = $this->confidence->assess(array_values(array_unique($sourceIds)), $this->ratings->all(), $catalog);

        // Synthèse « ce que disent les médias » déjà rédigée pour ce fait : affichée sans attendre le modèle.
        $story = null;
        try {
            $ids = array_values(array_filter(array_merge([$matches[0]['article']->id()], array_map(static fn (array $st) => $st['article']->id(), $around['story']))));
            $story = $this->summaries?->lookup($ids)['text'] ?? null;
        } catch (\Throwable) {
        }

        return ['matches' => $matches, 'confidence' => $confidence, 'searched' => true, 'sourcesTracked' => count($catalog), 'storySummary' => $story, 'rejected' => $rejected, 'verifiedBy' => $verifiedBy, 'factchecks' => $factchecks,
            'weak' => $weak];
    }

    /**
     * Réponse courte et lisible sur un téléphone : le verdict d'abord (une ligne, une icône), la raison,
     * quoi faire, puis la date, le résumé et deux liens pour vérifier soi-même.
     *
     * @param array<string, mixed>  $report
     * @param array<string, string> $sourceNames
     * @param bool   $bold    gras WhatsApp (*texte*) ; Telegram reçoit du texte brut
     * @param string $siteUrl adresse du site, pour le lien « tous les détails »
     */
    public static function format(array $report, array $sourceNames = [], ?\DateTimeImmutable $now = null, string $lang = 'fr', bool $bold = false, string $siteUrl = ''): string
    {
        $now ??= new \DateTimeImmutable();
        $b = static fn (string $t): string => $bold ? '*'.$t.'*' : $t;
        if (!$report['searched']) {
            return Phrases::t($lang, 'down');
        }

        $v = Verdict::decide($report, $sourceNames, $now);
        $key = $v['key'];
        $c = $report['confidence'] ?? [];
        $names = array_map(static fn (array $s): string => (string) $s['name'], is_array($c['sources'] ?? null) ? $c['sources'] : []);
        $list = implode(' · ', array_slice($names, 0, 4)).(count($names) > 4 ? ' +'.(count($names) - 4) : '');
        $matches = $report['matches'] ?? [];
        $weak = true === ($report['weak'] ?? false);

        $lines = [Verdict::ICON[$key].' '.$b(Phrases::t($lang, 'v_'.$key))];
        $lines[] = match ($key) {
            Verdict::FAUX, Verdict::VRAI, Verdict::VERIFIE, Verdict::DEMENTI => Phrases::t($lang, 'why_'.$key, $v['by'] ?? ''),
            Verdict::PROBABLE => Phrases::t($lang, 'why_probable', count($names)).' : '.$list,
            Verdict::A_CONFIRMER => match (true) {
                1 === count($names) => Phrases::t($lang, 'why_single_strong', $list),
                ($v['strong'] ?? 0) >= 1 => Phrases::t($lang, 'why_a_confirmer_one', count($names)).' : '.$list,
                default => Phrases::t($lang, 'why_a_confirmer', count($names)).' : '.$list,
            },
            Verdict::ANCIEN => Phrases::t($lang, 'why_ancien', ($v['date'] ?? $now)->format('d/m/Y'), count($names)),
            default => match (true) {
                [] === $matches => Phrases::t($lang, 'why_nothing', $report['sourcesTracked']),
                $weak => Phrases::t($lang, 'proche_hint'),
                default => Phrases::t($lang, 'why_single', $names[0] ?? ($sourceNames[(string) $matches[0]['article']->sourceId()] ?? (string) $matches[0]['article']->sourceId())),
            },
        };
        $lines[] = '👉 '.$b(Phrases::t($lang, 'do_'.$key));
        if (Verdict::NON_CONFIRME === $key && [] === $matches) {
            $lines[] = Phrases::t($lang, 'not_proof');
        }

        // La vérification du fact-checker, à lire en premier.
        foreach ($report['factchecks'] ?? [] as $f) {
            $a = $f['article'];
            $lines[] = '';
            $lines[] = '🧾 '.$b(Phrases::t($lang, 'factcheck', $sourceNames[(string) $a->sourceId()] ?? (string) $a->sourceId())).' ('.$a->publishedAtDate()->format('d/m/Y').')';
            $lines[] = '« '.mb_strimwidth($a->title(), 0, 160, '…').' »';
            $lines[] = (string) $a->link();
        }

        if ([] !== $matches) {
            $lines[] = '';
            $latest = max(array_map(static fn (array $m): \DateTimeImmutable => $m['article']->publishedAtDate(), $matches));
            $lines[] = '📅 '.Phrases::t($lang, 'latest', self::ago($latest, $now, $lang));
            $top = $matches[0]['article'];
            $age = (int) $top->publishedAtDate()->diff($now)->format('%a');
            if ($age > self::OLD_AFTER_DAYS && Verdict::ANCIEN !== $key) {
                $lines[] = '⚠️ '.Phrases::t($lang, 'old', $top->publishedAtDate()->format('d/m/Y'), $age);
            }

            $summary = trim((string) ($report['storySummary'] ?? ''));
            if ('' !== $summary && !$weak) {
                $lines[] = '';
                $lines[] = '📝 '.$b(Phrases::t($lang, 'in_brief'));
                $lines[] = mb_strlen($summary) > 700 ? rtrim(mb_substr($summary, 0, 700)).'…' : $summary;
            }

            $lines[] = '';
            $lines[] = '🔗 '.$b(Phrases::t($lang, $weak ? 'read_close' : 'read'));
            foreach (array_slice($matches, 0, 2) as $m) {
                $a = $m['article'];
                $lines[] = sprintf('• %s (%s) — %s', $sourceNames[(string) $a->sourceId()] ?? (string) $a->sourceId(), $a->publishedAtDate()->format('d/m'), mb_strimwidth($a->title(), 0, 80, '…'));
                $lines[] = (string) $a->link();
            }
            if ('' !== $siteUrl && null !== $top->id()) {
                $lines[] = '';
                $lines[] = '🌐 '.Phrases::t($lang, 'details').' '.rtrim($siteUrl, '/').'/articles/'.$top->id();
            }
        }
        $lines[] = '';
        $lines[] = 'ℹ️ '.Phrases::t($lang, 'footer');

        return implode("\n", $lines);
    }

    /** « aujourd'hui », « hier », « il y a 3 jours », sinon la date. */
    public static function ago(\DateTimeImmutable $date, \DateTimeImmutable $now, string $lang = 'fr'): string
    {
        $days = (int) $date->setTime(0, 0)->diff($now->setTime(0, 0))->format('%r%a');

        return match (true) {
            $days <= 0 => Phrases::t($lang, 'today'),
            1 === $days => Phrases::t($lang, 'yesterday'),
            $days <= 7 => Phrases::t($lang, 'days_ago', $days),
            default => $date->format('d/m/Y'),
        };
    }

    /** @return array<string, string> */
    public function sourceNames(): array
    {
        $names = [];
        foreach ($this->sources->all() as $s) {
            $names[$s->id()] = $s->name();
        }

        return $names;
    }
}
