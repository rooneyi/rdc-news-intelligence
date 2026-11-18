<?php

declare(strict_types=1);

namespace App\Domain\Source;

/**
 * Évaluation éditoriale d'un média, faite par l'administration selon une grille publique
 * (voir docs/VEILLE_RDC.md). Par défaut un média n'est pas évalué : aucune note n'est inventée.
 */
final readonly class Credibility
{
    public const RELIABILITY = [
        'trusted' => 'Très fiable',
        'reliable' => 'Fiable',
        'average' => 'Moyenne',
        'low_trust' => 'Faible',
        'unreliable' => 'Non fiable',
        'unrated' => 'Non évaluée',
    ];

    public const BIAS = [
        'neutral' => 'Neutre',
        'slight' => 'Légèrement orientée',
        'partisan' => 'Partisane',
        'extreme' => 'Très partisane',
        'unrated' => 'Non évaluée',
    ];

    public const TRANSPARENCY = [
        'high' => 'Élevée',
        'medium' => 'Moyenne',
        'low' => 'Faible',
        'unrated' => 'Non évaluée',
    ];

    public function __construct(
        public string $reliability = 'unrated',
        public string $bias = 'unrated',
        public string $transparency = 'unrated',
        public ?string $note = null,
        public ?\DateTimeImmutable $ratedAt = null,
    ) {
        foreach ([[$reliability, self::RELIABILITY], [$bias, self::BIAS], [$transparency, self::TRANSPARENCY]] as [$value, $allowed]) {
            if (!isset($allowed[$value])) {
                throw new \InvalidArgumentException(sprintf('Valeur de crédibilité inconnue : %s', $value));
            }
        }
    }

    public static function unrated(): self
    {
        return new self();
    }

    public function isRated(): bool
    {
        return 'unrated' !== $this->reliability;
    }

    /** Média de référence : très fiable ou fiable. */
    public function isStrong(): bool
    {
        return in_array($this->reliability, ['trusted', 'reliable'], true);
    }

    /** Média dont les informations demandent une vérification. */
    public function isWeak(): bool
    {
        return in_array($this->reliability, ['low_trust', 'unreliable'], true);
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return [
            'reliability' => $this->reliability,
            'reliabilityLabel' => self::RELIABILITY[$this->reliability],
            'bias' => $this->bias,
            'biasLabel' => self::BIAS[$this->bias],
            'transparency' => $this->transparency,
            'transparencyLabel' => self::TRANSPARENCY[$this->transparency],
            'note' => $this->note,
            'ratedAt' => $this->ratedAt?->format(\DateTimeInterface::ATOM),
        ];
    }
}
