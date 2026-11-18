<?php

declare(strict_types=1);

namespace App\Infrastructure\Messaging;

use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * Client Whapi.Cloud (passerelle WhatsApp) : lecture des webhooks, envoi de textes, téléchargement des vocaux.
 * Format : https://support.whapi.cloud/help-desk/receiving/webhooks/incoming-webhooks-format
 */
final class WhapiClient
{
    public function __construct(
        private readonly HttpClientInterface $httpClient,
        private readonly LoggerInterface $logger,
        #[Autowire('%env(default::WHAPI_TOKEN)%')]
        private readonly ?string $token = null,
        #[Autowire('%env(default::WHAPI_API_BASE)%')]
        private readonly ?string $apiBase = null,
    ) {
    }

    public function isConfigured(): bool
    {
        return '' !== trim((string) $this->token);
    }

    /** @return list<InboundMessage> */
    public function parse(array $payload): array
    {
        $root = isset($payload['messages']) ? $payload : ($payload['data'] ?? $payload);
        $raw = is_array($root['messages'] ?? null) ? $root['messages'] : [];
        $out = [];
        foreach ($raw as $m) {
            if (!is_array($m) || $this->truthy($m['from_me'] ?? false)) {
                continue;
            }
            $chatId = (string) ($m['chat_id'] ?? '');
            $id = (string) ($m['id'] ?? '');
            if ('' === $chatId || '' === $id) {
                continue;
            }
            $type = strtolower((string) ($m['type'] ?? ''));
            $isGroup = str_ends_with($chatId, '@g.us');
            $name = isset($m['from_name']) ? (string) $m['from_name'] : null;

            if ('text' === $type) {
                $body = trim((string) ($m['text']['body'] ?? ''));
                if ('' !== $body) {
                    $out[] = new InboundMessage($chatId, $id, 'text', $body, null, null, $isGroup, $name);
                }
                continue;
            }
            if ('link_preview' === $type) {
                $body = trim((string) ($m['link_preview']['body'] ?? ''));
                if ('' !== $body) {
                    $out[] = new InboundMessage($chatId, $id, 'text', $body, null, null, $isGroup, $name);
                }
                continue;
            }
            if (in_array($type, ['voice', 'audio'], true)) {
                $blob = is_array($m[$type] ?? null) ? $m[$type] : [];
                $url = $this->mediaLink($blob);
                $mediaId = (string) ($blob['id'] ?? '');
                if (null === $url && '' !== $mediaId) {
                    $url = rtrim($this->base(), '/').'/media/'.rawurlencode($mediaId);
                }
                $out[] = new InboundMessage($chatId, $id, 'voice', null, $url, (string) ($blob['mime_type'] ?? 'audio/ogg'), $isGroup, $name);
                continue;
            }
            if ('image' === $type) {
                $caption = trim((string) ($m['image']['caption'] ?? ''));
                $out[] = new InboundMessage($chatId, $id, 'image', '' === $caption ? null : $caption, null, null, $isGroup, $name);
                continue;
            }
            $out[] = new InboundMessage($chatId, $id, 'other', null, null, null, $isGroup, $name);
        }

        return $out;
    }

    public function sendText(string $chatId, string $body): bool
    {
        if (!$this->isConfigured()) {
            $this->logger->error('[Whapi] WHAPI_TOKEN manquant, message non envoyé');

            return false;
        }
        try {
            $response = $this->httpClient->request('POST', rtrim($this->base(), '/').'/messages/text', [
                'headers' => ['Authorization' => 'Bearer '.$this->token, 'Content-Type' => 'application/json'],
                'json' => ['to' => $chatId, 'body' => mb_substr($body, 0, 4000)],
                'timeout' => 30,
            ]);
            $ok = $response->getStatusCode() < 300;
            if (!$ok) {
                $this->logger->warning('[Whapi] envoi refusé', ['status' => $response->getStatusCode()]);
            }

            return $ok;
        } catch (\Throwable $e) {
            $this->logger->error('[Whapi] envoi impossible', ['error' => $e->getMessage()]);

            return false;
        }
    }

    public function download(string $url, int $maxBytes = 8_000_000): ?string
    {
        try {
            $response = $this->httpClient->request('GET', $url, [
                'headers' => $this->isConfigured() ? ['Authorization' => 'Bearer '.$this->token] : [],
                'timeout' => 60,
            ]);
            if ($response->getStatusCode() >= 400) {
                return null;
            }
            $content = $response->getContent(false);

            return '' === $content || strlen($content) > $maxBytes ? null : $content;
        } catch (\Throwable) {
            return null;
        }
    }

    private function base(): string
    {
        $b = trim((string) $this->apiBase);

        return '' === $b ? 'https://gate.whapi.cloud' : $b;
    }

    /** @param array<string, mixed> $blob */
    private function mediaLink(array $blob): ?string
    {
        foreach (['link', 'url', 'media_url', 'download_url'] as $k) {
            $v = $blob[$k] ?? null;
            if (is_string($v) && preg_match('#^https?://#i', $v)) {
                return $v;
            }
        }

        return null;
    }

    private function truthy(mixed $v): bool
    {
        return true === $v || (is_string($v) && in_array(strtolower($v), ['true', '1', 'yes'], true));
    }
}
