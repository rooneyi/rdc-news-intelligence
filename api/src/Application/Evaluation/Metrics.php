<?php

declare(strict_types=1);

namespace App\Application\Evaluation;

/**
 * Mesures d'évaluation (fonctions pures, testées) : exactitude, précision / rappel / F1
 * pour des étiquettes simples (langue, ton) et multiples (provinces, thèmes), et pour
 * une décision binaire (deux articles racontent-ils le même fait ?).
 */
final class Metrics
{
    /**
     * Étiquette unique par exemple.
     *
     * @param list<array{0: string, 1: string}> $pairs (attendu, prédit)
     *
     * @return array{n: int, accuracy: float, macroF1: float, perClass: array<string, array{precision: float, recall: float, f1: float, support: int}>, confusion: array<string, array<string, int>>}
     */
    public static function singleLabel(array $pairs): array
    {
        $labels = [];
        $confusion = [];
        $correct = 0;
        foreach ($pairs as [$gold, $pred]) {
            $labels[$gold] = true;
            $labels[$pred] = true;
            $confusion[$gold][$pred] = ($confusion[$gold][$pred] ?? 0) + 1;
            $correct += $gold === $pred ? 1 : 0;
        }
        ksort($labels);
        $perClass = [];
        foreach (array_keys($labels) as $label) {
            $tp = $confusion[$label][$label] ?? 0;
            $fp = 0;
            $fn = 0;
            foreach ($confusion as $g => $row) {
                foreach ($row as $p => $n) {
                    if ($p === $label && $g !== $label) {
                        $fp += $n;
                    }
                    if ($g === $label && $p !== $label) {
                        $fn += $n;
                    }
                }
            }
            $perClass[$label] = self::prf($tp, $fp, $fn) + ['support' => $tp + $fn];
        }
        $supported = array_filter($perClass, static fn ($c) => $c['support'] > 0);

        return [
            'n' => count($pairs),
            'accuracy' => [] === $pairs ? 0.0 : round($correct / count($pairs), 4),
            'macroF1' => [] === $supported ? 0.0 : round(array_sum(array_column($supported, 'f1')) / count($supported), 4),
            'perClass' => $perClass,
            'confusion' => $confusion,
        ];
    }

    /**
     * Plusieurs étiquettes par exemple (micro-moyenne : chaque étiquette compte une fois).
     *
     * @param list<array{0: list<string>, 1: list<string>}> $pairs (attendues, prédites)
     *
     * @return array{n: int, precision: float, recall: float, f1: float, exactMatch: float}
     */
    public static function multiLabel(array $pairs): array
    {
        $tp = $fp = $fn = $exact = 0;
        foreach ($pairs as [$gold, $pred]) {
            $gold = array_values(array_unique($gold));
            $pred = array_values(array_unique($pred));
            $common = count(array_intersect($gold, $pred));
            $tp += $common;
            $fp += count($pred) - $common;
            $fn += count($gold) - $common;
            $sortedGold = $gold;
            $sortedPred = $pred;
            sort($sortedGold);
            sort($sortedPred);
            $exact += $sortedGold === $sortedPred ? 1 : 0;
        }

        return ['n' => count($pairs)] + self::prf($tp, $fp, $fn) + [
            'exactMatch' => [] === $pairs ? 0.0 : round($exact / count($pairs), 4),
        ];
    }

    /**
     * Décision binaire.
     *
     * @param list<array{0: bool, 1: bool}> $pairs (attendu, prédit)
     *
     * @return array{n: int, precision: float, recall: float, f1: float, accuracy: float}
     */
    public static function binary(array $pairs): array
    {
        $tp = $fp = $fn = $tn = 0;
        foreach ($pairs as [$gold, $pred]) {
            match (true) {
                $gold && $pred => ++$tp,
                !$gold && $pred => ++$fp,
                $gold && !$pred => ++$fn,
                default => ++$tn,
            };
        }

        return ['n' => count($pairs)] + self::prf($tp, $fp, $fn) + [
            'accuracy' => [] === $pairs ? 0.0 : round(($tp + $tn) / count($pairs), 4),
        ];
    }

    /** @return array{precision: float, recall: float, f1: float} */
    private static function prf(int $tp, int $fp, int $fn): array
    {
        $p = $tp + $fp > 0 ? $tp / ($tp + $fp) : 0.0;
        $r = $tp + $fn > 0 ? $tp / ($tp + $fn) : 0.0;
        $f = $p + $r > 0 ? 2 * $p * $r / ($p + $r) : 0.0;

        return ['precision' => round($p, 4), 'recall' => round($r, 4), 'f1' => round($f, 4)];
    }
}
