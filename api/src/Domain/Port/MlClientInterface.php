<?php

declare(strict_types=1);

namespace App\Domain\Port;

use App\Domain\Article\Article;
use Symfony\Component\HttpFoundation\Response;

interface MlClientInterface
{
    /**
     * Streams NDJSON RAG response for a user query.
     */
    /**
     * @param list<string> $provinces filtre strict optionnel (veille)
     * @param list<string> $themes    filtre strict optionnel (veille)
     */
    public function streamCheck(string $query, int $topK = 5, string $channel = 'web', array $provinces = [], array $themes = []): Response;

    /**
     * Ask ML to index an ingested article (embeddings + vector store).
     *
     * @return array{status: string, id?: int|string}
     */
    public function indexArticle(Article $article): array;

    /**
     * Réponse RAG complète (non streamée) pour WhatsApp et les résumés.
     *
     * @param list<string> $provinces
     * @param list<string> $themes
     *
     * @return array{summary?: string, sources?: list<array<string, mixed>>, context?: array<string, mixed>, error?: string}
     */
    public function generate(string $query, int $topK = 3, string $channel = 'whatsapp', array $provinces = [], array $themes = []): array;

    /**
     * Langue, provinces, thèmes et sensibilité d'un texte.
     *
     * @return array<string, mixed>
     */
    public function enrich(string $title, string $content = '', bool $isQuery = false): array;

    /**
     * Vecteur de sens d'un texte (requête de recherche), vide si le service est indisponible.
     *
     * @return list<float>
     */
    public function embed(string $text): array;

    /**
     * Message vocal → texte (faster-whisper côté ML).
     *
     * @return array{text?: string, language?: string, language_probability?: float, duration?: float, context?: array<string, mixed>|null, error?: string}
     */
    public function transcribe(string $audio, string $filename = 'voice.ogg', ?string $languageHint = null): array;

    /**
     * Image → texte lu (OCR Tesseract côté ML), pour les captures d'écran et faux communiqués.
     *
     * @return array{text?: string, error?: string}
     */
    public function ocr(string $image, string $filename = 'image.jpg'): array;

    /**
     * Synthèse rédigée par le modèle de langage d'articles choisis par l'API.
     * mode « story » : même fait rapporté par plusieurs médias ; « digest » : note de veille.
     *
     * @param list<array{title: string, source: string, date: string, text: string}> $items
     *
     * @return array{text?: string, lang?: string, model?: string, ms?: int, error?: string}
     */
    public function summarize(string $mode, array $items, string $lang = 'fr', string $scope = '', int $days = 7): array;

    /**
     * Vérification par le modèle : quels articles rapportent le même fait précis que le message.
     *
     * @param list<array{id: int, title: string, text: string}> $items
     *
     * @return ?list<int> ids jugés « même fait », null si le modèle ne répond pas
     */
    public function claimMatch(string $claim, array $items): ?array;
}
