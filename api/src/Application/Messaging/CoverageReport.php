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
 * l'indice de confiance décrit la couverture. Aucun verdict vrai/faux.
 */
final class CoverageReport implements ClaimCoverage
{
    /** Similarité minimale entre le message et un article pour dire qu'il en parle. */
    public const MIN_SIMILARITY = 0.55;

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

        $matches = [];
        foreach ($this->embeddings->nearest($vector, [], [], self::MIN_SIMILARITY, 6) as $id => $sim) {
            $article = $this->articles->find((int) $id);
            if (null !== $article) {
                $matches[] = ['article' => $article, 'similarity' => $sim];
            }
        }
        if ([] === $matches) {
            return ['matches' => [], 'confidence' => null, 'searched' => true, 'sourcesTracked' => count($catalog)];
        }

        // Médias qui rapportent le même fait que l'article le plus proche, plus ceux des autres correspondances.
        $around = $this->stories->around($matches[0]['article']);
        $sourceIds = $around['sources'];
        foreach ($matches as $m) {
            if (null !== $m['article']->sourceId() && $m['similarity'] >= self::MIN_SIMILARITY + 0.1) {
                $sourceIds[] = $m['article']->sourceId();
            }
        }
        $confidence = $this->confidence->assess(array_values(array_unique($sourceIds)), $this->ratings->all(), $catalog);

        // Synthèse « ce que disent les médias » déjà rédigée pour ce fait : affichée sans attendre le modèle.
        $story = null;
        try {
            $ids = array_values(array_filter(array_merge([$matches[0]['article']->id()], array_map(static fn (array $st) => $st['article']->id(), $around['story']))));
            $story = $this->summaries?->lookup($ids)['text'] ?? null;
        } catch (\Throwable) {
        }

        return ['matches' => $matches, 'confidence' => $confidence, 'searched' => true, 'sourcesTracked' => count($catalog), 'storySummary' => $story];
    }

    /** Pastille de couleur par niveau : lisible d'un coup d'œil, avant tout texte. */
    private const DOT = ['confirme' => '🟢', 'recoupe' => '🔵', 'source_unique' => '🟡', 'a_verifier' => '🟠'];

    /**
     * Réponse courte et lisible sur un téléphone : le niveau d'abord, puis qui en parle, la date, deux liens.
     *
     * @param array{matches: list<array{article: Article, similarity: float}>, confidence: ?array<string, mixed>, searched: bool, sourcesTracked: int, storySummary?: ?string} $report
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
        if ([] === $report['matches']) {
            return implode("\n", [
                '⚪ '.$b(Phrases::t($lang, 'nothing_title')),
                Phrases::t($lang, 'nothing_count', $report['sourcesTracked']),
                '',
                Phrases::t($lang, 'nothing_advice'),
            ]);
        }

        $c = $report['confidence'] ?? [];
        $level = (string) ($c['level'] ?? 'source_unique');
        $names = array_map(static fn (array $s): string => (string) $s['name'], is_array($c['sources'] ?? null) ? $c['sources'] : []);
        $title = isset(self::DOT[$level]) ? Phrases::t($lang, 'short_'.$level) : (string) ($c['label'] ?? Phrases::t($lang, 'short_source_unique'));
        $lines = [(self::DOT[$level] ?? '🟡').' '.$b($title)];
        if (count($names) > 1) {
            $shown = array_slice($names, 0, 4);
            $lines[] = Phrases::t($lang, 'media_count', count($names)).' : '.implode(' · ', $shown).(count($names) > 4 ? ' +'.(count($names) - 4) : '');
        } elseif (1 === count($names)) {
            $lines[] = Phrases::t($lang, 'media_one', $names[0]);
        }

        $dates = array_map(static fn (array $m): \DateTimeImmutable => $m['article']->publishedAtDate(), $report['matches']);
        $latest = max($dates);
        $lines[] = '📅 '.Phrases::t($lang, 'latest', self::ago($latest, $now, $lang));
        $top = $report['matches'][0]['article'];
        $age = (int) $top->publishedAtDate()->diff($now)->format('%a');
        if ($age > self::OLD_AFTER_DAYS) {
            $lines[] = '⚠️ '.Phrases::t($lang, 'old', $top->publishedAtDate()->format('d/m/Y'), $age);
        }

        $summary = trim((string) ($report['storySummary'] ?? ''));
        if ('' !== $summary) {
            $lines[] = '';
            $lines[] = '📝 '.$b(Phrases::t($lang, 'in_brief'));
            $lines[] = mb_strlen($summary) > 700 ? rtrim(mb_substr($summary, 0, 700)).'…' : $summary;
        }

        $lines[] = '';
        $lines[] = '🔗 '.$b(Phrases::t($lang, 'read'));
        foreach (array_slice($report['matches'], 0, 2) as $m) {
            $a = $m['article'];
            $lines[] = sprintf('• %s (%s) — %s', $sourceNames[(string) $a->sourceId()] ?? (string) $a->sourceId(), $a->publishedAtDate()->format('d/m'), mb_strimwidth($a->title(), 0, 80, '…'));
            $lines[] = (string) $a->link();
        }
        if ('' !== $siteUrl && null !== $top->id()) {
            $lines[] = '';
            $lines[] = '🌐 '.Phrases::t($lang, 'details').' '.rtrim($siteUrl, '/').'/articles/'.$top->id();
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
