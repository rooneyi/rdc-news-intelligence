<?php

declare(strict_types=1);

namespace App\UserInterface\Controller;

use App\Crawler\CrawlRunner;
use App\Domain\Source\SourceRepository;
use App\Domain\Veille\VeilleReadModel;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/** Pilotage du crawler depuis l'administration : état de chaque source et test à la demande. */
#[IsGranted('ROLE_ADMIN')]
final class AdminSourcesController
{
    public function __construct(
        private readonly SourceRepository $sources,
        private readonly VeilleReadModel $read,
        private readonly CrawlRunner $runner,
    ) {
    }

    #[Route('/api/v1/admin/sources', name: 'api_v1_admin_sources', methods: ['GET'])]
    public function list(): JsonResponse
    {
        $all = $this->read->sourceStats();
        $week = $this->read->sourceStats(new \DateTimeImmutable('-7 days'));
        $items = [];
        foreach ($this->sources->all() as $s) {
            $items[] = $s->toArray() + [
                'articles' => $all[$s->id()]['total'] ?? 0,
                'articlesThisWeek' => $week[$s->id()]['total'] ?? 0,
                'lastCollectedAt' => $all[$s->id()]['lastCollectedAt'] ?? null,
                'lastPublishedAt' => $all[$s->id()]['lastPublishedAt'] ?? null,
            ];
        }

        return new JsonResponse(['items' => $items]);
    }

    /** Lit 3 articles de la source sans rien enregistrer (même logique que app:sources:check). */
    #[Route('/api/v1/admin/sources/{id}/test', name: 'api_v1_admin_sources_test', methods: ['POST'], requirements: ['id' => '[A-Za-z0-9_\-]+'])]
    public function test(string $id): JsonResponse
    {
        $source = $this->sources->findById($id);
        if (null === $source) {
            return new JsonResponse(['error' => 'Source inconnue'], Response::HTTP_NOT_FOUND);
        }
        $t = microtime(true);
        try {
            [$articles, $mode] = $this->runner->collect($source, 3);
            $error = null;
        } catch (\Throwable $e) {
            [$articles, $mode, $error] = [[], 'erreur', $e->getMessage()];
        }
        $avg = [] === $articles ? 0 : (int) (array_sum(array_map(static fn ($a) => mb_strlen($a['content']), $articles)) / count($articles));

        return new JsonResponse([
            'sourceId' => $id,
            'status' => [] === $articles ? 'echec' : ($avg < 300 ? 'faible' : 'ok'),
            'mode' => $mode,
            'articles' => count($articles),
            'withDate' => count(array_filter($articles, static fn ($a) => null !== $a['publishedAt'])),
            'avgChars' => $avg,
            'ms' => (int) ((microtime(true) - $t) * 1000),
            'samples' => array_map(static fn ($a) => ['title' => $a['title'], 'url' => $a['link'], 'publishedAt' => $a['publishedAt']], $articles),
            'error' => $error,
        ]);
    }
}
