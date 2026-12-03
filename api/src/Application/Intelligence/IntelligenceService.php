<?php

declare(strict_types=1);

namespace App\Application\Intelligence;

use App\Application\Veille\StoryMatcher;
use App\Domain\Port\MlClientInterface;
use App\Domain\Rdc\ActorCatalog;
use App\Domain\Rdc\RdcCatalog;
use App\Domain\Veille\VeilleReadModel;
use Doctrine\DBAL\Connection;
use Psr\Cache\CacheItemPoolInterface;

/**
 * Analyses qui vont au-delà de la recherche documentaire :
 *
 * - signaux : hausses anormales du volume d'articles par province et par thème ;
 * - acteurs : place des groupes armés, institutions, organisations et pays dans la couverture ;
 * - angles morts : provinces peu ou pas couvertes, ou couvertes par une seule source ;
 * - rumeurs : questions récurrentes reçues sur WhatsApp, regroupées, et ce que le corpus en dit.
 *
 * Toutes les méthodes sont explicables (comptages et seuils simples, documentés ici) :
 * un analyste doit pouvoir justifier chaque signal devant son équipe.
 */
final class IntelligenceService
{
    /** Fenêtre comparée (jours) et nombre de fenêtres de référence. */
    public const WINDOW = 7;
    public const BASELINE_WINDOWS = 4;

    /** Similarité de sens au-delà de laquelle deux messages reçus portent sur la même rumeur. */
    public const RUMOUR_SIMILARITY = 0.78;

    public function __construct(
        private readonly Connection $db,
        private readonly VeilleReadModel $read,
        private readonly ?MlClientInterface $ml = null,
        private readonly ?CacheItemPoolInterface $cache = null,
    ) {
    }

    /** @return list<float> vecteur du message (mis en cache), vide si le service ML ne répond pas */
    private function vectorOf(string $text): array
    {
        if (null === $this->ml) {
            return [];
        }
        $item = $this->cache?->getItem('claim_vec_'.hash('sha256', $text));
        if (null !== $item && $item->isHit()) {
            return (array) $item->get();
        }
        $v = $this->ml->embed(mb_substr($text, 0, 1000));
        if ([] !== $v && null !== $item) {
            $item->set($v);
            $item->expiresAfter(30 * 86400);
            $this->cache?->save($item);
        }

        return $v;
    }

    /** @param list<float> $a @param list<float> $b */
    private static function cosine(array $a, array $b): float
    {
        $dot = $na = $nb = 0.0;
        foreach ($a as $i => $x) {
            $y = $b[$i] ?? 0.0;
            $dot += $x * $y;
            $na += $x * $x;
            $nb += $y * $y;
        }

        return $na > 0 && $nb > 0 ? $dot / sqrt($na * $nb) : 0.0;
    }

    /**
     * Signal = (province, thème) dont le volume de la dernière fenêtre dépasse nettement sa moyenne
     * des fenêtres précédentes. Score de type Poisson : (observé − attendu) / √(attendu + 1).
     *
     * @return list<array<string, mixed>>
     */
    public function signals(int $limit = 12, ?\DateTimeImmutable $now = null): array
    {
        $now ??= new \DateTimeImmutable();
        $since = $now->modify('-'.(self::WINDOW * (self::BASELINE_WINDOWS + 1)).' days');
        $rows = $this->db->fetchAllAssociative(
            'SELECT provinces, themes, COALESCE(published_ts, created_at) AS d FROM articles
             WHERE COALESCE(published_ts, created_at) >= :since AND provinces IS NOT NULL',
            ['since' => $since->format('Y-m-d H:i:s')],
        );

        $cur = [];
        $base = [];
        $curStart = $now->modify('-'.self::WINDOW.' days');
        foreach ($rows as $r) {
            $isCur = new \DateTimeImmutable((string) $r['d']) >= $curStart;
            $provinces = self::list($r['provinces']);
            $themes = self::list($r['themes']);
            foreach ($provinces as $p) {
                foreach (array_merge(['*'], $themes) as $t) {
                    $key = $p.'|'.$t;
                    if ($isCur) {
                        $cur[$key] = ($cur[$key] ?? 0) + 1;
                    } else {
                        $base[$key] = ($base[$key] ?? 0) + 1;
                    }
                }
            }
        }

        $signals = [];
        foreach ($cur as $key => $n) {
            if ($n < 3) {
                continue;
            }
            $expected = ($base[$key] ?? 0) / self::BASELINE_WINDOWS;
            $score = ($n - $expected) / sqrt($expected + 1);
            $isNew = $expected < 0.25;
            if ($score < 2.0 && !$isNew) {
                continue;
            }
            [$p, $t] = explode('|', $key);
            $signals[] = [
                'province' => $p,
                'provinceName' => RdcCatalog::PROVINCES[$p]['name'] ?? $p,
                'theme' => '*' === $t ? null : $t,
                'themeLabel' => '*' === $t ? null : (RdcCatalog::THEMES[$t]['label'] ?? $t),
                'count' => $n,
                'expected' => round($expected, 1),
                'ratio' => $expected > 0 ? round($n / $expected, 1) : null,
                'score' => round($score, 1),
                'level' => $isNew ? 'nouveau' : ($score >= 4 ? 'fort' : 'modere'),
                'sensitive' => '*' !== $t && 'high' === (RdcCatalog::THEMES[$t]['sensitivity'] ?? null),
            ];
        }

        // Un signal par thème suffit : on retire « toute la province » s'il est expliqué par un thème.
        $byProvince = [];
        foreach ($signals as $s) {
            if (null !== $s['theme']) {
                $byProvince[$s['province']] = true;
            }
        }
        $signals = array_values(array_filter($signals, static fn ($s) => null !== $s['theme'] || !isset($byProvince[$s['province']])));
        usort($signals, static fn ($a, $b) => [$b['sensitive'], $b['score']] <=> [$a['sensitive'], $a['score']]);
        $signals = array_slice($signals, 0, $limit);

        foreach ($signals as &$s) {
            $feed = $this->read->feed([$s['province']], null === $s['theme'] ? [] : [$s['theme']], null, null, $curStart, null, 3, 0);
            $s['articles'] = array_map(static fn ($a) => $a->toArray(160), $feed['items']);
        }

        return $signals;
    }

    /**
     * Mentions d'acteurs sur la période et la période précédente de même durée.
     *
     * @return list<array<string, mixed>>
     */
    public function actors(int $days = 30, ?string $province = null): array
    {
        $now = new \DateTimeImmutable();
        $since = $now->modify("-$days days");
        $prev = $since->modify("-$days days");

        $select = [];
        $params = ['since' => $since->format('Y-m-d H:i:s'), 'prev' => $prev->format('Y-m-d H:i:s')];
        $i = 0;
        foreach (ActorCatalog::ACTORS as $code => $a) {
            $op = $a['cs'] ? '~' : '~*';
            $select[] = "SUM(CASE WHEN cur AND txt $op :p$i THEN 1 ELSE 0 END) AS \"c_$code\"";
            $select[] = "SUM(CASE WHEN NOT cur AND txt $op :p$i THEN 1 ELSE 0 END) AS \"b_$code\"";
            $params["p$i"] = $a['pattern'];
            ++$i;
        }
        $where = '';
        if (null !== $province && RdcCatalog::isProvince($province)) {
            $where = ' AND provinces LIKE :prov';
            $params['prov'] = '%,'.strtoupper($province).',%';
        }
        $row = $this->db->fetchAssociative(
            'SELECT '.implode(', ', $select).' FROM (
                SELECT title || \' \' || COALESCE(content, \'\') AS txt,
                       COALESCE(published_ts, created_at) >= :since AS cur
                FROM articles WHERE COALESCE(published_ts, created_at) >= :prev'.$where.'
             ) t',
            $params,
        ) ?: [];

        $out = [];
        foreach (ActorCatalog::ACTORS as $code => $a) {
            $c = (int) ($row["c_$code"] ?? 0);
            $b = (int) ($row["b_$code"] ?? 0);
            $out[] = [
                'code' => $code,
                'label' => $a['label'],
                'type' => $a['type'],
                'typeLabel' => ActorCatalog::TYPES[$a['type']],
                'count' => $c,
                'previous' => $b,
                'delta' => $c - $b,
                'trend' => 0 === $b ? ($c > 0 ? 'nouveau' : 'stable') : ($c >= $b * 1.5 ? 'hausse' : ($c <= $b * 0.66 ? 'baisse' : 'stable')),
                'query' => self::queryFor($a['label']),
            ];
        }
        usort($out, static fn ($x, $y) => $y['count'] <=> $x['count']);

        return $out;
    }

    /**
     * Provinces peu couvertes et dépendance à une seule source.
     *
     * @return array<string, mixed>
     */
    public function blindSpots(int $days = 30): array
    {
        $rows = $this->db->fetchAllAssociative(
            'SELECT provinces, source_id FROM articles WHERE COALESCE(published_ts, created_at) >= :since AND provinces IS NOT NULL',
            ['since' => (new \DateTimeImmutable("-$days days"))->format('Y-m-d H:i:s')],
        );
        $count = array_fill_keys(array_keys(RdcCatalog::PROVINCES), 0);
        $sources = array_fill_keys(array_keys(RdcCatalog::PROVINCES), []);
        foreach ($rows as $r) {
            foreach (self::list($r['provinces']) as $p) {
                if (!isset($count[$p])) {
                    continue;
                }
                ++$count[$p];
                if (null !== $r['source_id']) {
                    $sources[$p][$r['source_id']] = true;
                }
            }
        }
        $values = array_values($count);
        sort($values);
        $median = $values[intdiv(count($values), 2)];

        $provinces = [];
        foreach (RdcCatalog::PROVINCES as $code => $p) {
            $n = $count[$code];
            $s = count($sources[$code]);
            $provinces[] = [
                'code' => $code,
                'name' => $p['name'],
                'capital' => $p['capital'],
                'region' => $p['region'],
                'articles' => $n,
                'sources' => $s,
                'status' => 0 === $n ? 'silence' : ($s <= 1 ? 'source_unique' : ($n < max(2, $median * 0.25) ? 'faible' : 'couverte')),
            ];
        }
        usort($provinces, static fn ($a, $b) => [$a['articles'], $a['sources']] <=> [$b['articles'], $b['sources']]);

        return [
            'days' => $days,
            'median' => $median,
            'provinces' => $provinces,
            'silent' => count(array_filter($provinces, static fn ($p) => 'silence' === $p['status'])),
            'singleSource' => count(array_filter($provinces, static fn ($p) => 'source_unique' === $p['status'])),
        ];
    }

    /**
     * Questions reçues (WhatsApp et web) regroupées par similarité, avec ce que le corpus en dit.
     * Les numéros de téléphone et adresses e-mail sont masqués avant affichage.
     *
     * @return list<array<string, mixed>>
     */
    public function rumours(int $days = 7, int $minCount = 2, int $limit = 30): array
    {
        $rows = $this->db->fetchAllAssociative(
            'SELECT query, channel, created_at, chat_hash, coverage FROM check_requests WHERE created_at >= :since ORDER BY created_at DESC LIMIT 3000',
            ['since' => (new \DateTimeImmutable("-$days days"))->format('Y-m-d H:i:s')],
        );

        /** @var list<array{tokens: list<string>, vector: list<float>, items: list<array<string, mixed>>}> $clusters */
        $clusters = [];
        foreach ($rows as $r) {
            $tokens = StoryMatcher::tokens((string) $r['query']);
            if ([] === $tokens) {
                continue;
            }
            // Par le sens quand le service ML répond (« Ebola est revenu à Beni ? » ≈ « Ebola iko Beni tena ? »),
            // sinon par les mots communs.
            $vector = $this->vectorOf((string) $r['query']);
            $best = null;
            $bestScore = 0.0;
            foreach ($clusters as $i => $c) {
                $score = [] !== $vector && [] !== $c['vector']
                    ? (self::cosine($vector, $c['vector']) >= self::RUMOUR_SIMILARITY ? 1.0 : StoryMatcher::jaccard($tokens, $c['tokens']))
                    : StoryMatcher::jaccard($tokens, $c['tokens']);
                if ($score > $bestScore) {
                    [$best, $bestScore] = [$i, $score];
                }
            }
            if (null !== $best && $bestScore >= 0.34) {
                $clusters[$best]['items'][] = $r;
                if ([] === $clusters[$best]['vector']) {
                    $clusters[$best]['vector'] = $vector;
                }
                // Le noyau du groupe = les mots partagés, pour éviter que le groupe dérive.
                $clusters[$best]['tokens'] = array_values(array_unique(array_merge(
                    array_intersect($clusters[$best]['tokens'], $tokens) ?: $clusters[$best]['tokens'],
                )));
            } else {
                $clusters[] = ['tokens' => $tokens, 'vector' => $vector, 'items' => [$r]];
            }
        }

        $out = [];
        foreach ($clusters as $c) {
            $n = count($c['items']);
            if ($n < $minCount) {
                continue;
            }
            $sample = self::mask((string) $c['items'][0]['query']);
            $key = $c['tokens'];
            usort($key, static fn ($a, $b) => mb_strlen($b) <=> mb_strlen($a));
            // On essaie les mots-clés les plus longs et on garde celui qui trouve le plus d'articles.
            $feed = ['total' => 0, 'items' => []];
            foreach (array_slice($key, 0, 3) as $term) {
                $try = $this->read->feed([], [], null, $term, new \DateTimeImmutable('-30 days'), null, 3, 0, 'pertinence');
                if ($try['total'] > $feed['total']) {
                    $feed = $try;
                }
            }
            $channels = array_count_values(array_map(static fn ($i) => (string) $i['channel'], $c['items']));
            // Personnes distinctes (empreinte de conversation ; les anciens messages sans empreinte comptent un par un).
            $who = [];
            foreach ($c['items'] as $k => $i) {
                $who[] = $i['chat_hash'] ?? 'ancien-'.$k;
            }
            $people = count(array_unique($who));
            $botCoverage = null;
            foreach ($c['items'] as $i) {
                if (null !== ($i['coverage'] ?? null)) {
                    $botCoverage = (string) $i['coverage'];
                    break;
                }
            }
            $out[] = [
                'question' => mb_substr($sample, 0, 280),
                'count' => $n,
                'people' => $people,
                'botCoverage' => $botCoverage,
                'firstSeen' => (string) end($c['items'])['created_at'],
                'lastSeen' => (string) $c['items'][0]['created_at'],
                'channels' => $channels,
                'keywords' => array_slice($key, 0, 5),
                'corpus' => [
                    'articles' => $feed['total'],
                    'status' => 0 === $feed['total'] ? 'aucun_article' : ($feed['total'] < 2 ? 'peu_documente' : 'documente'),
                    'items' => array_map(static fn ($a) => $a->toArray(160), $feed['items']),
                ],
            ];
        }
        usort($out, static fn ($a, $b) => [$b['people'], $b['count']] <=> [$a['people'], $a['count']]);

        return array_slice($out, 0, $limit);
    }

    /**
     * Publie une rumeur vérifiée sur la page publique, avec une formulation relue par l'admin.
     *
     * @param list<int> $articleIds
     */
    public function publishRumour(string $question, ?string $note, string $coverage, array $articleIds, int $askedBy): int
    {
        return (int) $this->db->fetchOne(
            'INSERT INTO published_rumours (question, note, coverage, article_ids, asked_by, published_at) VALUES (:q, :n, :c, :ids, :a, :now) RETURNING id',
            ['q' => self::mask(mb_substr(trim($question), 0, 280)), 'n' => null === $note || '' === trim($note) ? null : self::mask(mb_substr(trim($note), 0, 1000)), 'c' => $coverage, 'ids' => json_encode(array_values(array_map('intval', $articleIds))), 'a' => max(1, $askedBy), 'now' => (new \DateTimeImmutable())->format('Y-m-d H:i:s')],
        );
    }

    /** @return array{yes: int, no: int, asked: int} retours « utile ? » sur les réponses du bot */
    public function feedbackStats(int $days = 30): array
    {
        $r = $this->db->fetchAssociative(
            'SELECT COUNT(*) FILTER (WHERE helpful) AS yes, COUNT(*) FILTER (WHERE helpful = false) AS no, COUNT(*) AS asked FROM check_requests WHERE created_at >= :since',
            ['since' => (new \DateTimeImmutable("-$days days"))->format('Y-m-d H:i:s')],
        ) ?: [];

        return ['yes' => (int) ($r['yes'] ?? 0), 'no' => (int) ($r['no'] ?? 0), 'asked' => (int) ($r['asked'] ?? 0)];
    }

    public function unpublishRumour(int $id): bool
    {
        return (int) $this->db->executeStatement('DELETE FROM published_rumours WHERE id = :id', ['id' => $id]) > 0;
    }

    /** @return list<array<string, mixed>> */
    public function publishedRumours(int $limit = 50): array
    {
        $rows = $this->db->fetchAllAssociative('SELECT id, question, note, coverage, article_ids, asked_by, published_at FROM published_rumours ORDER BY published_at DESC LIMIT '.max(1, min(200, $limit)));
        $out = [];
        foreach ($rows as $r) {
            $ids = json_decode((string) $r['article_ids'], true) ?: [];
            $articles = [] === $ids ? [] : $this->db->fetchAllAssociative(
                'SELECT id, title, source_id, link, published_at FROM articles WHERE id IN (?) ORDER BY published_at DESC',
                [$ids],
                [\Doctrine\DBAL\ArrayParameterType::INTEGER],
            );
            $out[] = [
                'id' => (int) $r['id'],
                'question' => (string) $r['question'],
                'note' => $r['note'],
                'coverage' => (string) $r['coverage'],
                'askedBy' => (int) $r['asked_by'],
                'publishedAt' => (string) $r['published_at'],
                'articles' => $articles,
            ];
        }

        return $out;
    }

    public static function mask(string $text): string
    {
        $text = (string) preg_replace('/[\w.+-]+@[\w-]+\.[\w.]+/u', '[e-mail]', $text);

        return (string) preg_replace('/\+?\d[\d\s().-]{7,}\d/', '[numéro]', $text);
    }

    /** @return list<string> */
    private static function list(mixed $raw): array
    {
        return null === $raw ? [] : array_values(array_filter(explode(',', (string) $raw)));
    }

    private static function queryFor(string $label): string
    {
        $first = trim(explode('/', explode('(', $label)[0])[0]);

        return $first;
    }
}
