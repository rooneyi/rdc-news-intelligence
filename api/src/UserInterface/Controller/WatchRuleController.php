<?php

declare(strict_types=1);

namespace App\UserInterface\Controller;

use App\Domain\Veille\AlertLog;
use App\Domain\Veille\WatchRule;
use App\Domain\Veille\WatchRuleRepository;
use JsonException;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/** Gestion des règles d'alerte (administration). */
#[IsGranted('ROLE_ADMIN')]
final class WatchRuleController
{
    public function __construct(
        private readonly WatchRuleRepository $rules,
        private readonly AlertLog $alerts,
    ) {
    }

    #[Route('/api/v1/admin/watch-rules', name: 'api_v1_admin_rules_list', methods: ['GET'])]
    public function list(): JsonResponse
    {
        return new JsonResponse(['items' => array_map(static fn (WatchRule $r) => $r->toArray(), $this->rules->all())]);
    }

    #[Route('/api/v1/admin/watch-rules', name: 'api_v1_admin_rules_create', methods: ['POST'])]
    public function create(Request $request): JsonResponse
    {
        try {
            $p = $request->toArray();
        } catch (JsonException) {
            return new JsonResponse(['error' => 'JSON invalide'], Response::HTTP_BAD_REQUEST);
        }
        try {
            $rule = WatchRule::create(
                (string) ($p['name'] ?? ''),
                $p['provinces'] ?? [],
                $p['themes'] ?? [],
                $p['keywords'] ?? [],
                (string) ($p['channel'] ?? 'webhook'),
                (string) ($p['target'] ?? ''),
                (bool) ($p['highOnly'] ?? false),
            );
        } catch (\InvalidArgumentException $e) {
            return new JsonResponse(['error' => $e->getMessage()], Response::HTTP_BAD_REQUEST);
        }

        return new JsonResponse($this->rules->save($rule)->toArray(), Response::HTTP_CREATED);
    }

    #[Route('/api/v1/admin/watch-rules/{id}', name: 'api_v1_admin_rules_delete', methods: ['DELETE'], requirements: ['id' => '\d+'])]
    public function delete(int $id): JsonResponse
    {
        $this->rules->delete($id);

        return new JsonResponse(null, Response::HTTP_NO_CONTENT);
    }

    #[Route('/api/v1/admin/alerts', name: 'api_v1_admin_alerts', methods: ['GET'])]
    public function alerts(Request $request): JsonResponse
    {
        return new JsonResponse(['items' => $this->alerts->latest((int) $request->query->get('limit', 50))]);
    }
}
