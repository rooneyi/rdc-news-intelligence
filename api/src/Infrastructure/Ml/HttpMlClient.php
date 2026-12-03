<?php

declare(strict_types=1);

namespace App\Infrastructure\Ml;

use App\Domain\Article\Article;
use App\Domain\Port\MlClientInterface;
use JsonException;
use Psr\Cache\CacheItemPoolInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Symfony\Contracts\HttpClient\Exception\TransportExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

final class HttpMlClient implements MlClientInterface
{
    public function __construct(
        private readonly HttpClientInterface $httpClient,
        #[Autowire('%env(ML_SERVICE_BASE_URL)%')]
        private readonly string $mlBaseUrl,
        #[Autowire('%env(ML_INTERNAL_TOKEN)%')]
        private readonly string $internalToken,
        #[Autowire(service: 'cache.app')]
        private readonly ?CacheItemPoolInterface $cache = null,
    ) {
    }

    public function streamCheck(string $query, int $topK = 5, string $channel = 'web', array $provinces = [], array $themes = []): Response
    {
        try {
            $upstream = $this->httpClient->request(
                'POST',
                rtrim($this->mlBaseUrl, '/').'/internal/v1/generate/stream',
                [
                    'headers' => $this->headers(),
                    'json' => [
                        'query' => $query,
                        'top_k' => $topK,
                        'channel' => $channel,
                        'provinces' => $provinces,
                        'themes' => $themes,
                    ],
                    'timeout' => 600, // délai d'inactivité : 0 provoquait une coupure immédiate du flux
                    'max_duration' => 1200,
                ],
            );
            $statusCode = $upstream->getStatusCode();
        } catch (TransportExceptionInterface) {
            return new JsonResponse(
                ['error' => 'Le service de recherche est momentanément indisponible.'],
                Response::HTTP_BAD_GATEWAY,
            );
        }

        if (Response::HTTP_OK !== $statusCode) {
            $upstreamBody = $upstream->getContent(false);
            try {
                $decoded = json_decode($upstreamBody, true, 512, JSON_THROW_ON_ERROR);
            } catch (JsonException) {
                $decoded = null;
            }
            $message = is_array($decoded)
                ? ($decoded['detail'] ?? $decoded['error'] ?? null)
                : null;

            return new JsonResponse(
                ['error' => is_string($message) ? $message : 'Le service de recherche n’a pas pu traiter la demande.'],
                $statusCode >= 400 && $statusCode < 600 ? $statusCode : Response::HTTP_BAD_GATEWAY,
            );
        }

        return new StreamedResponse(
            function () use ($upstream): void {
                if (function_exists('set_time_limit')) {
                    @set_time_limit(0);
                }

                try {
                    foreach ($this->httpClient->stream($upstream) as $chunk) {
                        if ($chunk->isTimeout()) {
                            continue;
                        }
                        $content = $chunk->getContent();
                        if ('' === $content) {
                            continue;
                        }
                        echo $content;
                        if (ob_get_level() > 0) {
                            @ob_flush();
                        }
                        flush();
                    }
                } catch (TransportExceptionInterface) {
                    $event = json_encode(
                        ['type' => 'error', 'message' => 'La connexion au service de recherche a été interrompue.'],
                        JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES,
                    );
                    echo ($event ?: '{"type":"error"}')."\n";
                    flush();
                }
            },
            Response::HTTP_OK,
            [
                'Content-Type' => 'application/x-ndjson; charset=utf-8',
                'Cache-Control' => 'no-cache, no-transform',
                'X-Accel-Buffering' => 'no',
            ],
        );
    }

    public function indexArticle(Article $article): array
    {
        try {
            $response = $this->httpClient->request(
                'POST',
                rtrim($this->mlBaseUrl, '/').'/internal/v1/index',
                [
                    'headers' => $this->headers(),
                    'json' => [
                        'id' => $article->id(),
                        'title' => $article->title(),
                        'content' => $article->content(),
                        'source_id' => $article->sourceId(),
                        'link' => $article->link(),
                        'hash' => $article->hash()->value,
                        'categories' => $article->categories(),
                        'image' => $article->image(),
                        'published_at' => $article->publishedAt(),
                    ],
                    'timeout' => 60,
                ],
            );

            return $response->toArray(false);
        } catch (TransportExceptionInterface|\Throwable) {
            return ['status' => 'error', 'message' => 'indexation_indisponible'];
        }
    }

    public function generate(string $query, int $topK = 3, string $channel = 'whatsapp', array $provinces = [], array $themes = []): array
    {
        try {
            $response = $this->httpClient->request('POST', rtrim($this->mlBaseUrl, '/').'/internal/v1/generate', [
                'headers' => $this->headers(),
                'json' => [
                    'query' => $query,
                    'top_k' => $topK,
                    'channel' => $channel,
                    'provinces' => $provinces,
                    'themes' => $themes,
                ],
                'timeout' => 30,
                'max_duration' => 600,
            ]);
            $data = $response->toArray(false);
            if ($response->getStatusCode() >= 400) {
                return ['error' => (string) ($data['detail'] ?? 'génération indisponible')];
            }

            return $data;
        } catch (\Throwable) {
            return ['error' => 'service_indisponible'];
        }
    }

    public function enrich(string $title, string $content = '', bool $isQuery = false): array
    {
        try {
            $response = $this->httpClient->request('POST', rtrim($this->mlBaseUrl, '/').'/internal/v1/enrich', [
                'headers' => $this->headers(),
                'json' => ['title' => $title, 'content' => mb_substr($content, 0, 20000), 'is_query' => $isQuery],
                'timeout' => 20,
            ]);

            return $response->getStatusCode() < 400 ? $response->toArray(false) : [];
        } catch (\Throwable) {
            return [];
        }
    }

    /**
     * Appelé à chaque recherche : si le service ML ne répond pas, on ne réessaie pas avant
     * une minute, pour que la recherche par mots-clés reste rapide.
     */
    public function embed(string $text): array
    {
        $down = $this->cache?->getItem('ml_embed_down');
        if (null !== $down && $down->isHit()) {
            return [];
        }
        try {
            $response = $this->httpClient->request('POST', rtrim($this->mlBaseUrl, '/').'/internal/v1/embed', [
                'headers' => $this->headers(),
                'json' => ['text' => mb_substr($text, 0, 2000)],
                'timeout' => 3,
                'max_duration' => 5,
            ]);
            if ($response->getStatusCode() >= 400) {
                return [];
            }
            $vector = $response->toArray(false)['embedding'] ?? [];

            return is_array($vector) ? array_values(array_map('floatval', $vector)) : [];
        } catch (\Throwable) {
            if (null !== $down && null !== $this->cache) {
                $this->cache->save($down->set(true)->expiresAfter(60));
            }

            return [];
        }
    }

    public function transcribe(string $audio, string $filename = 'voice.ogg', ?string $languageHint = null): array
    {
        $boundary = 'rdc'.bin2hex(random_bytes(8));
        $body = "--$boundary\r\n"
            .'Content-Disposition: form-data; name="file"; filename="'.addslashes($filename)."\"\r\n"
            ."Content-Type: application/octet-stream\r\n\r\n"
            .$audio."\r\n--$boundary--\r\n";
        $url = rtrim($this->mlBaseUrl, '/').'/internal/v1/transcribe';
        if (null !== $languageHint && '' !== $languageHint) {
            $url .= '?language='.rawurlencode($languageHint);
        }
        try {
            $response = $this->httpClient->request('POST', $url, [
                'headers' => $this->headers() + ['Content-Type' => 'multipart/form-data; boundary='.$boundary],
                'body' => $body,
                'timeout' => 30,
                'max_duration' => 300,
            ]);
            $data = $response->toArray(false);
            if ($response->getStatusCode() >= 400) {
                return ['error' => (string) ($data['detail'] ?? 'transcription indisponible')];
            }

            return $data;
        } catch (\Throwable) {
            return ['error' => 'service_indisponible'];
        }
    }

    public function summarize(string $mode, array $items, string $lang = 'fr', string $scope = '', int $days = 7): array
    {
        try {
            $response = $this->httpClient->request('POST', rtrim($this->mlBaseUrl, '/').'/internal/v1/summarize', [
                'headers' => $this->headers(),
                'json' => ['mode' => $mode, 'items' => array_slice($items, 0, 20), 'lang' => $lang, 'scope' => $scope, 'days' => $days],
                'timeout' => 30,
                'max_duration' => 180,
            ]);
            $data = $response->toArray(false);
            if ($response->getStatusCode() >= 400) {
                return ['error' => (string) ($data['detail'] ?? 'synthèse indisponible')];
            }

            return $data;
        } catch (\Throwable) {
            return ['error' => 'service_indisponible'];
        }
    }

    public function claimMatch(string $claim, array $items): ?array
    {
        // Modèle éteint : on ne le réinterroge pas avant deux minutes, la réponse reste rapide.
        $down = $this->cache?->getItem('ml_claim_match_down');
        if (null !== $down && $down->isHit()) {
            return null;
        }
        try {
            $response = $this->httpClient->request('POST', rtrim($this->mlBaseUrl, '/').'/internal/v1/claim-match', [
                'headers' => $this->headers(),
                'json' => ['claim' => mb_substr($claim, 0, 2000), 'items' => array_slice($items, 0, 8)],
                'timeout' => 8,
                'max_duration' => 12,
            ]);
            if ($response->getStatusCode() < 400) {
                $data = $response->toArray(false);

                return array_values(array_map('intval', (array) ($data['same'] ?? [])));
            }
        } catch (\Throwable) {
        }
        if (null !== $down) {
            $down->set(true);
            $down->expiresAfter(120);
            $this->cache?->save($down);
        }

        return null;
    }

    public function ocr(string $image, string $filename = 'image.jpg'): array
    {
        $boundary = 'rdc'.bin2hex(random_bytes(8));
        $body = "--$boundary\r\n"
            .'Content-Disposition: form-data; name="file"; filename="'.addslashes($filename)."\"\r\n"
            ."Content-Type: application/octet-stream\r\n\r\n"
            .$image."\r\n--$boundary--\r\n";
        try {
            $response = $this->httpClient->request('POST', rtrim($this->mlBaseUrl, '/').'/internal/v1/ocr', [
                'headers' => $this->headers() + ['Content-Type' => 'multipart/form-data; boundary='.$boundary],
                'body' => $body,
                'timeout' => 30,
                'max_duration' => 120,
            ]);
            $data = $response->toArray(false);
            if ($response->getStatusCode() >= 400) {
                return ['error' => (string) ($data['detail'] ?? 'lecture d’image indisponible')];
            }

            return ['text' => (string) ($data['text'] ?? '')];
        } catch (\Throwable) {
            return ['error' => 'service_indisponible'];
        }
    }

    /** @return array<string, string> */
    private function headers(): array
    {
        return [
            'X-Internal-Token' => $this->internalToken,
            'Accept' => 'application/json',
        ];
    }
}
