<?php

declare(strict_types=1);

namespace App\UserInterface\Controller;

use App\Application\Crawl\CrawlQueue;
use App\Application\Read\GetAdminOverview\GetAdminOverviewHandler;
use App\Application\Read\GetAdminOverview\GetAdminOverviewQuery;
use App\Application\Read\GetCrawlerStatus\GetCrawlerStatusHandler;
use App\Application\Read\GetCrawlerStatus\GetCrawlerStatusQuery;
use App\Application\Read\ListCorpusStats\ListCorpusStatsHandler;
use App\Application\Read\ListCorpusStats\ListCorpusStatsQuery;
use App\Application\Write\RunCrawl\RunCrawlCommand;
use App\Application\Write\RunCrawl\RunCrawlHandler;
use JsonException;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[IsGranted('ROLE_ADMIN')]
final class AdminController
{
    public function __construct(
        private readonly GetAdminOverviewHandler $overview,
        private readonly GetCrawlerStatusHandler $crawlerStatus,
        private readonly ListCorpusStatsHandler $corpus,
        private readonly RunCrawlHandler $runCrawl,
        private readonly CrawlQueue $queue,
        #[Autowire('%env(default:crawler_mode_default:CRAWLER_MODE)%')]
        private readonly string $crawlerMode = 'sync',
    ) {
    }

    #[Route('/api/v1/admin/overview', name: 'api_v1_admin_overview', methods: ['GET'])]
    public function overview(): JsonResponse
    {
        return new JsonResponse(($this->overview)(new GetAdminOverviewQuery()));
    }

    #[Route('/api/v1/admin/crawler', name: 'api_v1_admin_crawler_status', methods: ['GET'])]
    public function crawlerStatus(): JsonResponse
    {
        return new JsonResponse(($this->crawlerStatus)(new GetCrawlerStatusQuery()));
    }

    #[Route('/api/v1/admin/crawler/run', name: 'api_v1_admin_crawler_run', methods: ['POST'])]
    public function crawlerRun(Request $request): JsonResponse
    {
        try {
            $payload = [] === $request->getContent() ? [] : $request->toArray();
        } catch (JsonException) {
            return new JsonResponse(['error' => 'JSON invalide'], Response::HTTP_BAD_REQUEST);
        }

        $limit = isset($payload['limit']) && is_numeric($payload['limit']) ? (int) $payload['limit'] : 50;
        $sourceId = isset($payload['sourceId']) && is_string($payload['sourceId']) ? $payload['sourceId'] : null;
        // « historique » : remonte les archives des sources (flux paginés, sitemaps) au lieu des derniers articles.
        $history = 'historique' === ($payload['mode'] ?? null);
        if ($history && 'worker' !== $this->crawlerMode) {
            return new JsonResponse(['error' => 'La collecte historique tourne dans le worker (CRAWLER_MODE=worker).'], Response::HTTP_CONFLICT);
        }

        // Avec le worker (Docker), la collecte part en arrière-plan : réponse immédiate.
        if ('worker' === $this->crawlerMode) {
            if ($this->queue->pending() > 0) {
                return new JsonResponse(['status' => 'busy', 'error' => 'Une collecte est déjà en attente ou en cours.'], Response::HTTP_CONFLICT);
            }

            return new JsonResponse(['status' => 'queued', 'job' => $this->queue->enqueue($limit, $sourceId, $history ? 'historique' : 'manuel')], Response::HTTP_ACCEPTED);
        }

        $result = ($this->runCrawl)(new RunCrawlCommand($limit, $sourceId));
        $status = 'completed' === ($result['status'] ?? '') ? Response::HTTP_OK : (
            'busy' === ($result['status'] ?? '') ? Response::HTTP_CONFLICT : Response::HTTP_BAD_GATEWAY
        );

        return new JsonResponse($result, $status);
    }

    #[Route('/api/v1/admin/corpus', name: 'api_v1_admin_corpus', methods: ['GET'])]
    public function corpus(): JsonResponse
    {
        return new JsonResponse(($this->corpus)(new ListCorpusStatsQuery()));
    }
}
