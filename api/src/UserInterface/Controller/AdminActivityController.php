<?php

declare(strict_types=1);

namespace App\UserInterface\Controller;

use App\Domain\Source\SourceRatingRepository;
use App\Domain\Source\SourceRepository;
use App\Domain\Veille\VeilleReadModel;
use Doctrine\DBAL\Connection;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/** Tableau de bord d'administration : activité de publication, répartition par source, ton, couverture. */
#[IsGranted('ROLE_ADMIN')]
final class AdminActivityController
{
    public function __construct(
        private readonly Connection $db,
        private readonly VeilleReadModel $read,
        private readonly SourceRepository $sources,
        private readonly SourceRatingRepository $ratings,
    ) {
    }

    #[Route('/api/v1/admin/activity', name: 'api_v1_admin_activity', methods: ['GET'])]
    public function activity(Request $request): JsonResponse
    {
        $days = max(7, min(90, (int) $request->query->get('days', 30)));
        $today = new \DateTimeImmutable('today');
        $since = $today->modify('-'.($days - 1).' days');

        $rows = $this->db->fetchAllKeyValue(
            "SELECT to_char(date_trunc('day', COALESCE(published_ts, created_at)), 'YYYY-MM-DD') AS d, COUNT(*)
             FROM articles WHERE COALESCE(published_ts, created_at) >= :since GROUP BY 1",
            ['since' => $since->format('Y-m-d H:i:s')],
        );
        $publications = [];
        for ($d = $since; $d <= $today; $d = $d->modify('+1 day')) {
            $key = $d->format('Y-m-d');
            $publications[] = ['date' => $key, 'count' => (int) ($rows[$key] ?? 0)];
        }

        $names = [];
        foreach ($this->sources->all() as $s) {
            $names[$s->id()] = $s->name();
        }
        $bySource = [];
        foreach ($this->read->sourceStats($since) as $id => $stat) {
            $bySource[] = ['id' => $id, 'name' => $names[$id] ?? $id, 'count' => $stat['total']];
        }
        usort($bySource, static fn ($a, $b) => $b['count'] <=> $a['count']);
        $top = array_slice($bySource, 0, 7);
        $rest = array_sum(array_column(array_slice($bySource, 7), 'count'));
        if ($rest > 0) {
            $top[] = ['id' => null, 'name' => 'Autres sources', 'count' => $rest];
        }

        $week = $this->read->provinceCounts(new \DateTimeImmutable('-7 days'));
        $enriched = (int) $this->db->fetchOne('SELECT COUNT(*) FROM articles WHERE enriched');
        $total = $this->read->totalArticles();

        return new JsonResponse([
            'days' => $days,
            'publications' => $publications,
            'sources' => $top,
            'tones' => $this->read->toneCounts($since),
            'totals' => [
                'articles' => $total,
                'articlesPeriod' => array_sum(array_column($publications, 'count')),
                'sources' => $this->sources->countEnabled(),
                'activeSources' => count($bySource),
                'ratedSources' => count(array_filter($this->ratings->all(), static fn ($c) => $c->isRated())),
                'provincesCovered' => count(array_filter($week, static fn ($p) => $p['total'] > 0)),
                'enrichedShare' => $total > 0 ? round($enriched / $total, 3) : 0,
            ],
        ]);
    }
}
