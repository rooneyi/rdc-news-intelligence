<?php

declare(strict_types=1);

namespace App\Application\Veille;

use App\Application\Intelligence\IntelligenceService;
use App\Domain\Port\MlClientInterface;
use App\Domain\Rdc\RdcCatalog;
use App\Domain\Veille\VeilleReadModel;

/**
 * Note de veille périodique (hebdomadaire par défaut) : chiffres, tendances, articles sensibles,
 * et, sur demande, une synthèse rédigée par le RAG à partir des seuls articles de la période.
 */
final class DigestBuilder
{
    public function __construct(
        private readonly VeilleReadModel $read,
        private readonly MlClientInterface $ml,
        private readonly IntelligenceService $intel,
    ) {
    }

    /** @return array<string, mixed> */
    public function build(int $days = 7, ?string $province = null, ?string $theme = null, bool $withSummary = false): array
    {
        $days = max(1, min(90, $days));
        $now = new \DateTimeImmutable();
        $since = $now->modify("-$days days");
        $prevSince = $since->modify("-$days days");
        $provinces = null !== $province ? RdcCatalog::provinces($province) : [];
        $themes = null !== $theme ? RdcCatalog::themes($theme) : [];

        $current = $this->read->provinceCounts($since);
        $previous = $this->read->provinceCounts($prevSince, $since);

        $trend = [];
        foreach ($current as $code => $c) {
            if ([] !== $provinces && !in_array($code, $provinces, true)) {
                continue;
            }
            $before = $previous[$code]['total'] ?? 0;
            $trend[] = [
                'code' => $code,
                'name' => RdcCatalog::PROVINCES[$code]['name'],
                'total' => $c['total'],
                'previous' => $before,
                'delta' => $c['total'] - $before,
                'high' => $c['high'],
                'topTheme' => $this->topKey($c['themes']),
            ];
        }
        usort($trend, static fn ($a, $b) => $b['total'] <=> $a['total']);

        $sensitive = $this->read->feed($provinces, [] !== $themes ? $themes : ['securite', 'sante', 'humanitaire'], null, null, $since, null, 8, 0);
        $latest = $this->read->feed($provinces, $themes, null, null, $since, null, 10, 0);

        $digest = [
            'period' => ['days' => $days, 'from' => $since->format(DATE_ATOM), 'to' => $now->format(DATE_ATOM)],
            'scope' => [
                'provinces' => array_map(static fn ($c) => RdcCatalog::PROVINCES[$c]['name'], $provinces),
                'themes' => array_map(static fn ($c) => RdcCatalog::THEMES[$c]['label'], $themes),
            ],
            'totals' => [
                'articles' => $latest['total'],
                'sensitive' => $sensitive['total'],
                'themes' => $this->read->themeCounts($since, $provinces[0] ?? null),
                'langs' => $this->read->langCounts($since),
            ],
            'provinces' => array_slice(array_values(array_filter($trend, static fn ($t) => $t['total'] > 0 || [] !== $provinces)), 0, 26),
            'sensitive' => array_map(static fn ($a) => $a->toArray(200), $sensitive['items']),
            'latest' => array_map(static fn ($a) => $a->toArray(200), $latest['items']),
            'signals' => array_values(array_filter(
                array_map(static fn ($s) => array_diff_key($s, ['articles' => true]), $this->intel->signals(8)),
                static fn ($s) => [] === $provinces || in_array($s['province'], $provinces, true),
            )),
            'summary' => null,
            'method' => 'Comptages sur les articles collectés (date de publication, à défaut date de collecte). '
                .'Un article peut concerner plusieurs provinces et thèmes. Les volumes reflètent la couverture médiatique, pas l’intensité réelle des événements.',
        ];

        if ($withSummary && $latest['total'] > 0) {
            $scope = [] !== $provinces ? ' en '.implode(', ', $digest['scope']['provinces']) : ' en RDC';
            $res = $this->ml->generate(
                sprintf('Quels sont les principaux faits rapportés%s ces %d derniers jours ?', $scope, $days),
                5,
                'digest',
                $provinces,
                $themes,
            );
            $digest['summary'] = $res['summary'] ?? null;
            $digest['summarySources'] = $res['sources'] ?? [];
        }

        return $digest;
    }

    /** Version texte courte, pour WhatsApp ou un e-mail. */
    public function toText(array $d): string
    {
        $scope = [] !== $d['scope']['provinces'] ? implode(', ', $d['scope']['provinces']) : 'RDC';
        $lines = [sprintf('📰 Note de veille — %s — %d derniers jours', $scope, $d['period']['days'])];
        $lines[] = sprintf('%d articles, dont %d sur des sujets sensibles.', $d['totals']['articles'], $d['totals']['sensitive']);
        $top = array_slice($d['provinces'], 0, 5);
        if ([] !== $top && [] === $d['scope']['provinces']) {
            $lines[] = 'Provinces les plus couvertes : '.implode(', ', array_map(
                static fn ($p) => sprintf('%s (%d%s)', $p['name'], $p['total'], $p['delta'] > 0 ? ', +'.$p['delta'] : ''),
                $top,
            ));
        }
        arsort($d['totals']['themes']);
        $themes = array_filter($d['totals']['themes']);
        if ([] !== $themes) {
            $lines[] = 'Thèmes : '.implode(', ', array_map(
                static fn ($k, $v) => (RdcCatalog::THEMES[$k]['label'] ?? $k).' '.$v,
                array_keys($themes),
                $themes,
            ));
        }
        if (!empty($d['signals'])) {
            $lines[] = '';
            $lines[] = '📈 Signaux de la semaine :';
            foreach (array_slice($d['signals'], 0, 4) as $s) {
                $lines[] = sprintf(
                    '• %s%s : %d articles%s',
                    $s['provinceName'],
                    $s['themeLabel'] ? ' · '.$s['themeLabel'] : '',
                    $s['count'],
                    'nouveau' === $s['level'] ? ' (sujet nouveau)' : sprintf(' (≈ %s habituellement)', $s['expected']),
                );
            }
        }
        if (!empty($d['summary'])) {
            $lines[] = '';
            $lines[] = trim((string) $d['summary']);
        }
        if ([] !== $d['sensitive']) {
            $lines[] = '';
            $lines[] = 'À suivre :';
            foreach (array_slice($d['sensitive'], 0, 4) as $a) {
                $lines[] = '• '.$a['title'].' — '.($a['url'] ?? '');
            }
        }

        return implode("\n", $lines);
    }

    /** @param array<string, int> $counts */
    private function topKey(array $counts): ?string
    {
        arsort($counts);
        $k = array_key_first($counts);

        return null !== $k && $counts[$k] > 0 ? $k : null;
    }
}
