<?php

declare(strict_types=1);

namespace App\Application\Trust;

use App\Domain\Source\Credibility;
use App\Domain\Source\Source;

/**
 * Indice de confiance d'un fait : combine le nombre de médias distincts qui le rapportent
 * (recoupement) et la fiabilité évaluée de ces médias. Il décrit l'état de la couverture,
 * il ne dit pas si l'information est vraie.
 */
final class ConfidenceIndex
{
    public const LEVELS = [
        'confirme' => 'Confirmé par plusieurs médias fiables',
        'recoupe' => 'Recoupé',
        'source_unique' => 'Source unique',
        'a_verifier' => 'À vérifier',
    ];

    /**
     * @param list<string>                $sourceIds   médias distincts rapportant le fait
     * @param array<string, Credibility>  $ratings     notes connues
     * @param array<string, Source>       $sources     catalogue, par identifiant
     *
     * @return array<string, mixed>
     */
    public function assess(array $sourceIds, array $ratings, array $sources): array
    {
        $sourceIds = array_values(array_unique(array_filter($sourceIds, static fn ($id) => '' !== $id)));
        $strong = 0;
        $weak = 0;
        $details = [];
        foreach ($sourceIds as $id) {
            $credibility = $ratings[$id] ?? Credibility::unrated();
            $authority = isset($sources[$id]) && $sources[$id]->isAuthority();
            if ($authority || $credibility->isStrong()) {
                ++$strong;
            }
            if ($credibility->isWeak()) {
                ++$weak;
            }
            $details[] = [
                'id' => $id,
                'name' => isset($sources[$id]) ? $sources[$id]->name() : $id,
                'authority' => $authority,
                'reliability' => $credibility->reliability,
                'reliabilityLabel' => Credibility::RELIABILITY[$credibility->reliability],
            ];
        }
        $count = count($sourceIds);

        $level = match (true) {
            ($count >= 3 && $strong >= 1) || ($count >= 2 && $strong >= 2) => 'confirme',
            $count >= 2 => 'recoupe',
            1 === $count && $weak > 0 => 'a_verifier',
            default => 'source_unique',
        };

        return [
            'level' => $level,
            'label' => self::LEVELS[$level],
            'summary' => self::summary($level, $count, $strong, $weak),
            'count' => $count,
            'strong' => $strong,
            'weak' => $weak,
            'sources' => $details,
        ];
    }

    private static function summary(string $level, int $count, int $strong, int $weak): string
    {
        $text = match ($level) {
            'confirme' => sprintf('%d médias distincts rapportent ce fait, dont %d jugé(s) fiable(s) ou institutionnel(s).', $count, $strong),
            'recoupe' => sprintf('%d médias distincts rapportent ce fait ; aucun n’est encore évalué comme fiable.', $count),
            'a_verifier' => 'Un seul média rapporte ce fait, et sa fiabilité est jugée faible : à vérifier avant de relayer.',
            default => 'Un seul média rapporte ce fait pour l’instant : attendre d’autres sources avant de conclure.',
        };
        if ($weak > 0 && 'a_verifier' !== $level) {
            $text .= sprintf(' %d média(s) à fiabilité faible parmi eux.', $weak);
        }

        return $text;
    }
}
