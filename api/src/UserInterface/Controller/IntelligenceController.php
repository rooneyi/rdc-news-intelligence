<?php

declare(strict_types=1);

namespace App\UserInterface\Controller;

use App\Application\Intelligence\IntelligenceService;
use App\Domain\Rdc\ActorCatalog;
use App\Domain\Rdc\RdcCatalog;
use App\Domain\Source\SourceRepository;
use App\Domain\Veille\VeilleReadModel;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/** Signaux, acteurs, angles morts (publics), rumeurs (admin) et flux RSS. */
final class IntelligenceController
{
    public function __construct(
        private readonly IntelligenceService $intel,
        private readonly VeilleReadModel $read,
        private readonly SourceRepository $sources,
        #[Autowire('%env(default:frontend_default_url:FRONTEND_BASE_URL)%')]
        private readonly string $frontendUrl = 'http://localhost:3000',
    ) {
    }

    #[Route('/api/v1/signals', name: 'api_v1_signals', methods: ['GET'])]
    public function signals(Request $request): JsonResponse
    {
        return new JsonResponse([
            'window' => IntelligenceService::WINDOW,
            'baselineWindows' => IntelligenceService::BASELINE_WINDOWS,
            'items' => $this->intel->signals(max(1, min(30, (int) $request->query->get('limit', 12)))),
            'method' => sprintf(
                'Pour chaque province et thème, le nombre d’articles des %d derniers jours est comparé à la moyenne des %d périodes précédentes. '
                .'Score = (observé − attendu) / √(attendu + 1) ; signal à partir de 2, fort à partir de 4, « nouveau » quand le sujet était absent. '
                .'Il faut au moins 3 articles. Un signal mesure un pic de couverture médiatique, pas forcément un événement.',
                IntelligenceService::WINDOW,
                IntelligenceService::BASELINE_WINDOWS,
            ),
        ], 200, ['Cache-Control' => 'public, max-age=300']);
    }

    #[Route('/api/v1/actors', name: 'api_v1_actors', methods: ['GET'])]
    public function actors(Request $request): JsonResponse
    {
        $days = max(1, min(180, (int) $request->query->get('days', 30)));
        $province = (string) $request->query->get('province', '') ?: null;

        return new JsonResponse([
            'days' => $days,
            'types' => ActorCatalog::TYPES,
            'items' => $this->intel->actors($days, $province),
        ], 200, ['Cache-Control' => 'public, max-age=300']);
    }

    #[Route('/api/v1/blind-spots', name: 'api_v1_blind_spots', methods: ['GET'])]
    public function blindSpots(Request $request): JsonResponse
    {
        return new JsonResponse(
            $this->intel->blindSpots(max(7, min(180, (int) $request->query->get('days', 30)))),
            200,
            ['Cache-Control' => 'public, max-age=600'],
        );
    }

    #[IsGranted('ROLE_ADMIN')]
    #[Route('/api/v1/admin/rumours', name: 'api_v1_admin_rumours', methods: ['GET'])]
    public function rumours(Request $request): JsonResponse
    {
        return new JsonResponse([
            'days' => $days = max(1, min(60, (int) $request->query->get('days', 7))),
            'items' => $this->intel->rumours($days, max(1, (int) $request->query->get('min', 2))),
        ]);
    }

    /**
     * Flux RSS 2.0 filtrable (province, thème, langue) : reprise automatique par une radio, un site
     * ou un lecteur RSS. Les liens pointent vers l'article original (le média garde son audience).
     */
    #[Route('/api/v1/rss', name: 'api_v1_rss', methods: ['GET'])]
    public function rss(Request $request): Response
    {
        $provinces = RdcCatalog::provinces((string) $request->query->get('province', ''));
        $themes = RdcCatalog::themes((string) $request->query->get('theme', ''));
        $lang = (string) $request->query->get('lang', '');
        $feed = $this->read->feed($provinces, $themes, isset(RdcCatalog::LANGS[$lang]) ? $lang : null, null, null, null, 40, 0);

        $names = [];
        foreach ($this->sources->all() as $s) {
            $names[$s->id()] = $s->name();
        }
        $scope = array_merge(
            array_map(static fn ($c) => RdcCatalog::PROVINCES[$c]['name'], $provinces),
            array_map(static fn ($c) => RdcCatalog::THEMES[$c]['label'], $themes),
        );
        $title = 'RDC News Intelligence'.([] === $scope ? '' : ' — '.implode(', ', $scope));
        $front = rtrim($this->frontendUrl, '/');
        $e = static fn (?string $s): string => htmlspecialchars((string) $s, ENT_XML1 | ENT_QUOTES, 'UTF-8');

        $xml = '<?xml version="1.0" encoding="UTF-8"?>'."\n"
            .'<rss version="2.0" xmlns:atom="http://www.w3.org/2005/Atom"><channel>'
            .'<title>'.$e($title).'</title>'
            .'<link>'.$e($front.'/articles').'</link>'
            .'<atom:link href="'.$e($request->getUri()).'" rel="self" type="application/rss+xml"/>'
            .'<description>'.$e('Actualité de la RDC classée par province et par thème.').'</description>'
            .'<language>fr</language>';
        foreach ($feed['items'] as $a) {
            $categories = array_merge(
                array_map(static fn ($c) => RdcCatalog::PROVINCES[$c]['name'] ?? $c, $a->provinces()),
                array_map(static fn ($c) => RdcCatalog::THEMES[$c]['label'] ?? $c, $a->themes()),
            );
            $xml .= '<item>'
                .'<title>'.$e($a->title()).'</title>'
                .'<link>'.$e($a->link() ?? $front.'/articles/'.$a->id()).'</link>'
                .'<guid isPermaLink="false">rdcni-'.$a->id().'</guid>'
                .'<pubDate>'.$a->publishedAtDate()->format(DATE_RSS).'</pubDate>'
                .'<source url="'.$e($front.'/articles/'.$a->id()).'">'.$e($names[$a->sourceId() ?? ''] ?? $a->sourceId()).'</source>'
                .'<description>'.$e(mb_substr($a->content(), 0, 400)).'</description>';
            foreach ($categories as $cat) {
                $xml .= '<category>'.$e($cat).'</category>';
            }
            $xml .= '</item>';
        }
        $xml .= '</channel></rss>';

        return new Response($xml, 200, [
            'Content-Type' => 'application/rss+xml; charset=utf-8',
            'Cache-Control' => 'public, max-age=600',
            'Access-Control-Allow-Origin' => '*',
        ]);
    }
}
