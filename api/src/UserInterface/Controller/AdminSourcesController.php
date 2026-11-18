<?php

declare(strict_types=1);

namespace App\UserInterface\Controller;

use App\Crawler\CrawlRunner;
use App\Domain\Source\Credibility;
use App\Domain\Source\SourceRatingRepository;
use App\Domain\Source\SourceRepository;
use App\Domain\Veille\VeilleReadModel;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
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
        private readonly SourceRatingRepository $ratings,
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
                'credibility' => $this->ratings->find($s->id())->toArray(),
            ];
        }

        return new JsonResponse([
            'items' => $items,
            'scales' => ['reliability' => Credibility::RELIABILITY, 'bias' => Credibility::BIAS, 'transparency' => Credibility::TRANSPARENCY],
        ]);
    }

    /** Évaluation éditoriale d'un média (grille dans docs/VEILLE_RDC.md). */
    #[Route('/api/v1/admin/sources/{id}/credibility', name: 'api_v1_admin_sources_credibility', methods: ['PUT'], requirements: ['id' => '[A-Za-z0-9_\-]+'])]
    public function rate(string $id, Request $request): JsonResponse
    {
        if (null === $this->sources->findById($id)) {
            return new JsonResponse(['error' => 'Source inconnue'], Response::HTTP_NOT_FOUND);
        }
        $body = json_decode($request->getContent(), true);
        if (!is_array($body)) {
            return new JsonResponse(['error' => 'Corps JSON attendu'], Response::HTTP_BAD_REQUEST);
        }
        try {
            $credibility = new Credibility(
                (string) ($body['reliability'] ?? 'unrated'),
                (string) ($body['bias'] ?? 'unrated'),
                (string) ($body['transparency'] ?? 'unrated'),
                isset($body['note']) && '' !== trim((string) $body['note']) ? mb_substr(trim((string) $body['note']), 0, 1000) : null,
            );
        } catch (\InvalidArgumentException $e) {
            return new JsonResponse(['error' => $e->getMessage()], Response::HTTP_UNPROCESSABLE_ENTITY);
        }
        $this->ratings->save($id, $credibility);

        return new JsonResponse(['id' => $id, 'credibility' => $this->ratings->find($id)->toArray()]);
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
