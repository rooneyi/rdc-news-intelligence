<?php

declare(strict_types=1);

namespace App\UserInterface\Controller;

use App\Application\Write\CreateCheck\CreateCheckCommand;
use App\Application\Write\CreateCheck\CreateCheckHandler;
use App\Domain\Check\Channel;
use App\Domain\Rdc\RdcCatalog;
use JsonException;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\RateLimiter\RateLimiterFactory;
use Symfony\Component\Routing\Attribute\Route;

final class CheckController
{
    public function __construct(
        private readonly CreateCheckHandler $handler,
        #[Autowire(service: 'limiter.checks')]
        private readonly RateLimiterFactory $checksLimiter,
    ) {
    }

    #[Route('/api/v1/checks/stream', name: 'api_v1_checks_stream', methods: ['POST'])]
    public function stream(Request $request): Response
    {
        $limiter = $this->checksLimiter->create($request->getClientIp() ?: 'anon');
        if (!$limiter->consume(1)->isAccepted()) {
            return new JsonResponse(['error' => 'Trop de requêtes. Réessayez plus tard.'], Response::HTTP_TOO_MANY_REQUESTS);
        }

        try {
            $payload = $request->toArray();
        } catch (JsonException) {
            return new JsonResponse(['error' => 'Le corps doit contenir un objet JSON valide.'], Response::HTTP_BAD_REQUEST);
        }

        $query = $payload['query'] ?? null;
        if (!is_string($query)) {
            return new JsonResponse(['error' => 'La question est obligatoire.'], Response::HTTP_BAD_REQUEST);
        }

        $channelRaw = $payload['channel'] ?? 'web';
        $channel = is_string($channelRaw) ? (Channel::tryFrom($channelRaw) ?? Channel::Web) : Channel::Web;
        $topK = isset($payload['top_k']) && is_numeric($payload['top_k']) ? max(1, min(20, (int) $payload['top_k'])) : 5;

        try {
            return ($this->handler)(new CreateCheckCommand(
                $query,
                $channel,
                $topK,
                RdcCatalog::provinces($payload['provinces'] ?? []),
                RdcCatalog::themes($payload['themes'] ?? []),
            ));
        } catch (\InvalidArgumentException $e) {
            return new JsonResponse(['error' => $e->getMessage()], Response::HTTP_BAD_REQUEST);
        }
    }
}
