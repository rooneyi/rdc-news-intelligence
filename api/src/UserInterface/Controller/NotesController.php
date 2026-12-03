<?php

declare(strict_types=1);

namespace App\UserInterface\Controller;

use App\Application\Veille\VeilleNotes;
use App\Domain\Rdc\RdcCatalog;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\Routing\Attribute\Route;

/** Notes de veille rédigées par l'IA (publiques). */
final class NotesController
{
    public function __construct(private readonly VeilleNotes $notes)
    {
    }

    #[Route('/api/v1/notes', name: 'api_v1_notes', methods: ['GET'])]
    public function index(): JsonResponse
    {
        return new JsonResponse(['items' => $this->notes->index()], 200, ['Cache-Control' => 'public, max-age=300']);
    }

    #[Route('/api/v1/notes/{scope}', name: 'api_v1_note', methods: ['GET'], requirements: ['scope' => '[A-Za-z]{2,3}'])]
    public function show(string $scope): JsonResponse
    {
        $scope = strtoupper($scope);
        if (VeilleNotes::NATIONAL !== $scope && !isset(RdcCatalog::PROVINCES[$scope])) {
            return new JsonResponse(['error' => 'Province inconnue'], 404);
        }
        $note = $this->notes->latest($scope);

        return null === $note
            ? new JsonResponse(['note' => null, 'name' => VeilleNotes::scopeName($scope)], 200, ['Cache-Control' => 'public, max-age=120'])
            : new JsonResponse(['note' => $note], 200, ['Cache-Control' => 'public, max-age=300']);
    }
}
