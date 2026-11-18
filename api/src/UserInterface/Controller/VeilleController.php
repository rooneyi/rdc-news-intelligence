<?php

declare(strict_types=1);

namespace App\UserInterface\Controller;

use App\Application\Veille\DigestBuilder;
use App\Domain\Rdc\RdcCatalog;
use App\Domain\Source\SourceRepository;
use App\Domain\Veille\VeilleReadModel;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/** API de veille médiatique : fil filtrable, carte par province, note périodique. */
final class VeilleController
{
    public function __construct(
        private readonly VeilleReadModel $read,
        private readonly DigestBuilder $digest,
        private readonly SourceRepository $sources,
    ) {
    }

    /** Référentiels publics (provinces, thèmes, langues, sources) : aucun jeton requis. */
    #[Route('/api/v1/meta', name: 'api_v1_meta', methods: ['GET'])]
    public function meta(): JsonResponse
    {
        $data = RdcCatalog::toArray();
        $data['sources'] = array_map(static fn ($s) => $s->toArray(), $this->sources->allEnabled());

        return new JsonResponse($data, 200, ['Cache-Control' => 'public, max-age=3600']);
    }

    #[IsGranted('ROLE_ANALYST')]
    #[Route('/api/v1/veille/feed', name: 'api_v1_veille_feed', methods: ['GET'])]
    public function feed(Request $request): JsonResponse
    {
        $limit = max(1, min(100, (int) $request->query->get('limit', 30)));
        $page = max(1, (int) $request->query->get('page', 1));
        $lang = $request->query->get('lang');
        $result = $this->read->feed(
            RdcCatalog::provinces((string) $request->query->get('province', '')),
            RdcCatalog::themes((string) $request->query->get('theme', '')),
            is_string($lang) && '' !== $lang ? $lang : null,
            (string) $request->query->get('q', '') ?: null,
            $this->since($request),
            (string) $request->query->get('source', '') ?: null,
            $limit,
            ($page - 1) * $limit,
        );

        return new JsonResponse([
            'total' => $result['total'],
            'page' => $page,
            'limit' => $limit,
            'items' => array_map(static fn ($a) => $a->toArray(), $result['items']),
        ]);
    }

    /** Données de la carte : volume par province, part sensible, thème dominant, évolution. */
    #[IsGranted('ROLE_ANALYST')]
    #[Route('/api/v1/veille/provinces', name: 'api_v1_veille_provinces', methods: ['GET'])]
    public function provinces(Request $request): JsonResponse
    {
        $days = $this->days($request);
        $now = new \DateTimeImmutable();
        $since = $now->modify("-$days days");
        $current = $this->read->provinceCounts($since);
        $previous = $this->read->provinceCounts($since->modify("-$days days"), $since);
        $out = [];
        foreach (RdcCatalog::PROVINCES as $code => $p) {
            $c = $current[$code];
            arsort($c['themes']);
            $top = array_key_first($c['themes']);
            $out[] = [
                'code' => $code,
                'name' => $p['name'],
                'capital' => $p['capital'],
                'region' => $p['region'],
                'total' => $c['total'],
                'high' => $c['high'],
                'previous' => $previous[$code]['total'],
                'delta' => $c['total'] - $previous[$code]['total'],
                'themes' => $c['themes'],
                'topTheme' => null !== $top && $c['themes'][$top] > 0 ? $top : null,
            ];
        }

        return new JsonResponse(['days' => $days, 'provinces' => $out]);
    }

    #[IsGranted('ROLE_ANALYST')]
    #[Route('/api/v1/veille/digest', name: 'api_v1_veille_digest', methods: ['GET'])]
    public function digest(Request $request): Response
    {
        $province = (string) $request->query->get('province', '') ?: null;
        $theme = (string) $request->query->get('theme', '') ?: null;
        $data = $this->digest->build($this->days($request), $province, $theme, $request->query->getBoolean('summary'));
        if ('text' === $request->query->get('format')) {
            return new Response($this->digest->toText($data), 200, ['Content-Type' => 'text/plain; charset=utf-8']);
        }

        return new JsonResponse($data);
    }

    private function days(Request $request): int
    {
        return max(1, min(90, (int) $request->query->get('days', 7)));
    }

    private function since(Request $request): ?\DateTimeImmutable
    {
        $raw = (string) $request->query->get('since', '');
        if ('' === $raw) {
            return $request->query->has('days') ? new \DateTimeImmutable('-'.$this->days($request).' days') : null;
        }
        try {
            return new \DateTimeImmutable($raw);
        } catch (\Throwable) {
            return null;
        }
    }
}
