<?php

declare(strict_types=1);

namespace App\UserInterface\Controller;

use App\Domain\Rdc\RdcCatalog;
use App\Domain\Source\Credibility;
use App\Domain\Source\SourceRatingRepository;
use App\Domain\Source\SourceRepository;
use App\Domain\Veille\VeilleReadModel;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\Routing\Attribute\Route;

/** Catalogue public des médias suivis, avec leur évaluation et leur activité. */
final class PublicSourcesController
{
    public function __construct(
        private readonly SourceRepository $sources,
        private readonly SourceRatingRepository $ratings,
        private readonly VeilleReadModel $read,
    ) {
    }

    #[Route('/api/v1/sources', name: 'api_v1_sources', methods: ['GET'])]
    public function list(): JsonResponse
    {
        $month = $this->read->sourceStats(new \DateTimeImmutable('-30 days'));
        $all = $this->read->sourceStats();
        $items = [];
        foreach ($this->sources->allEnabled() as $s) {
            $items[] = [
                'id' => $s->id(),
                'name' => $s->name(),
                'url' => $s->url(),
                'kind' => $s->kind(),
                'authority' => $s->isAuthority(),
                'lang' => $s->lang(),
                'coverage' => array_map(
                    static fn (string $code) => ['code' => $code, 'name' => RdcCatalog::PROVINCES[$code]['name'] ?? $code],
                    $s->coverage(),
                ),
                'articles' => $all[$s->id()]['total'] ?? 0,
                'articles30d' => $month[$s->id()]['total'] ?? 0,
                'lastPublishedAt' => $all[$s->id()]['lastPublishedAt'] ?? null,
                'credibility' => $this->ratings->find($s->id())->toArray(),
            ];
        }
        usort($items, static fn ($a, $b) => [$b['articles30d'], $a['name']] <=> [$a['articles30d'], $b['name']]);

        return new JsonResponse([
            'items' => $items,
            'scales' => ['reliability' => Credibility::RELIABILITY, 'bias' => Credibility::BIAS, 'transparency' => Credibility::TRANSPARENCY],
        ], 200, ['Cache-Control' => 'public, max-age=300']);
    }
}
