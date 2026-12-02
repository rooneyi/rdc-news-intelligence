<?php

declare(strict_types=1);

namespace App\Application\Messaging;

use App\Application\Trust\ConfidenceIndex;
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
    ) {
    }

    /**
     * @return array{matches: list<array{article: Article, similarity: float}>, confidence: ?array<string, mixed>, searched: bool, sourcesTracked: int}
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
        $sourceIds = $this->stories->around($matches[0]['article'])['sources'];
        foreach ($matches as $m) {
            if (null !== $m['article']->sourceId() && $m['similarity'] >= self::MIN_SIMILARITY + 0.1) {
                $sourceIds[] = $m['article']->sourceId();
            }
        }
        $confidence = $this->confidence->assess(array_values(array_unique($sourceIds)), $this->ratings->all(), $catalog);

        return ['matches' => $matches, 'confidence' => $confidence, 'searched' => true, 'sourcesTracked' => count($catalog)];
    }

    /**
     * @param array{matches: list<array{article: Article, similarity: float}>, confidence: ?array<string, mixed>, searched: bool, sourcesTracked: int} $report
     * @param array<string, string> $sourceNames
     */
    public static function format(array $report, array $sourceNames = [], ?\DateTimeImmutable $now = null): string
    {
        $now ??= new \DateTimeImmutable();
        if (!$report['searched']) {
            return 'Le service de recherche est momentanément indisponible. Réessayez dans quelques minutes.';
        }
        if ([] === $report['matches']) {
            return implode("\n", [
                sprintf('🔎 Aucun des %d médias suivis n’a publié cette information.', $report['sourcesTracked']),
                '',
                'Cela ne prouve pas qu’elle est fausse, mais prudence avant de la partager : attendez un média reconnu ou une source officielle.',
                '',
                'Synthèse de presse, pas un verdict.',
            ]);
        }

        $c = $report['confidence'] ?? [];
        $names = array_map(static fn (array $s): string => (string) $s['name'], is_array($c['sources'] ?? null) ? $c['sources'] : []);
        $lines = [
            sprintf('🔎 %s — %s', (string) ($c['label'] ?? 'Couverture'), (string) ($c['summary'] ?? '')),
        ];
        if ([] !== $names) {
            $lines[] = '📰 '.implode(', ', array_slice($names, 0, 6)).(count($names) > 6 ? '…' : '');
        }

        $top = $report['matches'][0]['article'];
        $age = (int) $top->publishedAtDate()->diff($now)->format('%a');
        if ($age > self::OLD_AFTER_DAYS) {
            $lines[] = '';
            $lines[] = sprintf('⚠️ L’article le plus proche date du %s (il y a %d jours). Une information ancienne repartagée comme nouvelle est une ruse fréquente.', $top->publishedAtDate()->format('d/m/Y'), $age);
        }

        $lines[] = '';
        $lines[] = '📚 Articles :';
        foreach (array_slice($report['matches'], 0, 3) as $i => $m) {
            $a = $m['article'];
            $lines[] = sprintf(
                '%d. %s (%s, %s) %s',
                $i + 1,
                mb_strimwidth($a->title(), 0, 110, '…'),
                $sourceNames[(string) $a->sourceId()] ?? (string) $a->sourceId(),
                $a->publishedAtDate()->format('d/m/Y'),
                (string) $a->link(),
            );
        }
        $lines[] = '';
        $lines[] = 'Synthèse de presse, pas un verdict : lisez les articles et vérifiez les dates. AIDE pour les alertes.';

        return implode("\n", $lines);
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
