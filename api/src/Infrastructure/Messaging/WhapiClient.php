<?php

declare(strict_types=1);

namespace App\Infrastructure\Messaging;

use App\Application\Messaging\MessagingGateway;
use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * Client Whapi.Cloud (passerelle WhatsApp, groupes compris) : lecture des webhooks, envoi, médias.
 * Format : https://support.whapi.cloud/help-desk/receiving/webhooks/incoming-webhooks-format
 */
final class WhapiClient implements MessagingGateway
{
    public function __construct(
        private readonly HttpClientInterface $httpClient,
        private readonly LoggerInterface $logger,
        #[Autowire('%env(default::WHAPI_TOKEN)%')]
        private readonly ?string $token = null,
        #[Autowire('%env(default::WHAPI_API_BASE)%')]
        private readonly ?string $apiBase = null,
        /** Numéro WhatsApp du bot (chiffres seulement), pour reconnaître « @bot » et les réponses au bot dans les groupes. */
        #[Autowire('%env(default::WHATSAPP_BOT_NUMBER)%')]
        private readonly ?string $botNumber = null,
    ) {
    }

    public function channel(): string
    {
        return 'whatsapp';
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
        $bot = self::digits((string) $this->botNumber);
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
            $ctx = is_array($m['context'] ?? null) ? $m['context'] : [];

            $kind = 'other';
            $text = null;
            $mediaRef = null;
            $mime = null;
            if ('text' === $type) {
                $kind = 'text';
                $text = trim((string) ($m['text']['body'] ?? ''));
            } elseif ('link_preview' === $type) {
                $kind = 'text';
                $text = trim((string) ($m['link_preview']['body'] ?? ''));
            } elseif (in_array($type, ['voice', 'audio'], true)) {
                $kind = 'voice';
                $blob = is_array($m[$type] ?? null) ? $m[$type] : [];
                $mediaRef = $this->mediaRef($blob);
                $mime = (string) ($blob['mime_type'] ?? 'audio/ogg');
            } elseif ('image' === $type) {
                $kind = 'image';
                $blob = is_array($m['image'] ?? null) ? $m['image'] : [];
                $text = trim((string) ($blob['caption'] ?? ''));
                $mediaRef = $this->mediaRef($blob);
                $mime = (string) ($blob['mime_type'] ?? 'image/jpeg');
            }
            if ('text' === $kind && '' === (string) $text) {
                continue;
            }

            // Mentions : liste fournie par Whapi, ou « @243… » dans le texte.
            $mentions = array_map(static fn ($x): string => self::digits((string) $x), is_array($ctx['mentions'] ?? null) ? $ctx['mentions'] : []);
            $mentionsBot = '' !== $bot && (in_array($bot, $mentions, true) || str_contains((string) $text, '@'.$bot));

            // Message cité (réponse à un autre message).
            $quotedId = isset($ctx['quoted_id']) ? (string) $ctx['quoted_id'] : null;
            $quoted = is_array($ctx['quoted_content'] ?? null) ? $ctx['quoted_content'] : [];
            $quotedType = isset($ctx['quoted_type']) ? strtolower((string) $ctx['quoted_type']) : null;
            $quotedText = null;
            $quotedMedia = null;
            if (null !== $quotedId) {
                $quotedText = trim((string) ($quoted['body'] ?? $quoted['caption'] ?? $quoted['text']['body'] ?? $quoted['image']['caption'] ?? ''));
                if ('image' === $quotedType) {
                    $quotedMedia = $this->mediaRef(is_array($quoted['image'] ?? null) ? $quoted['image'] : $quoted);
                }
                $quotedText = '' === $quotedText ? null : $quotedText;
            }
            $repliesToBot = '' !== $bot && null !== $quotedId && self::digits((string) ($ctx['quoted_author'] ?? '')) === $bot;

            $out[] = new InboundMessage(
                chatId: $chatId,
                messageId: $id,
                kind: $kind,
                text: '' === (string) $text ? null : $text,
                mediaRef: $mediaRef,
                mediaMime: $mime,
                isGroup: str_ends_with($chatId, '@g.us'),
                senderName: isset($m['from_name']) ? (string) $m['from_name'] : null,
                channel: 'whatsapp',
                mentionsBot: $mentionsBot,
                repliesToBot: $repliesToBot,
                forwarded: $this->truthy($ctx['forwarded'] ?? false),
                forwardScore: (int) ($ctx['forwarding_score'] ?? 0),
                quotedId: $quotedId,
                quotedKind: $quotedType,
                quotedText: $quotedText,
                quotedMediaRef: $quotedMedia,
            );
        }

        return $out;
    }

    /** Retire la mention du bot d'un texte (« @243… vrai ? » → « vrai ? »). */
    public function stripMention(string $text): string
    {
        $bot = self::digits((string) $this->botNumber);

        return '' === $bot ? $text : trim(str_replace('@'.$bot, '', $text));
    }

    public function typing(string $chatId): void
    {
        if (!$this->isConfigured()) {
            return;
        }
        try {
            $this->httpClient->request('PUT', rtrim($this->base(), '/').'/presences/'.rawurlencode($chatId), [
                'headers' => ['Authorization' => 'Bearer '.$this->token, 'Content-Type' => 'application/json'],
                'json' => ['presence' => 'typing', 'delay' => 15],
                'timeout' => 4,
            ])->getStatusCode();
        } catch (\Throwable) {
            // Indicateur de confort : on n'interrompt jamais la réponse pour lui.
        }
    }

    public function sendText(string $chatId, string $body, ?string $replyToId = null): bool
    {
        if (!$this->isConfigured()) {
            $this->logger->error('[Whapi] WHAPI_TOKEN manquant, message non envoyé');

            return false;
        }
        $json = ['to' => $chatId, 'body' => mb_substr($body, 0, 4000)];
        if (null !== $replyToId && '' !== $replyToId) {
            $json['quoted'] = $replyToId;
        }
        try {
            $response = $this->httpClient->request('POST', rtrim($this->base(), '/').'/messages/text', [
                'headers' => ['Authorization' => 'Bearer '.$this->token, 'Content-Type' => 'application/json'],
                'json' => $json,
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

    public function fetchMedia(string $ref, int $maxBytes = 8_000_000): ?string
    {
        if (!preg_match('#^https://#i', $ref)) {
            return null;
        }
        // Le jeton ne part que vers la passerelle Whapi, jamais vers un hôte tiers.
        $toGateway = parse_url($ref, PHP_URL_HOST) === parse_url($this->base(), PHP_URL_HOST);
        try {
            $response = $this->httpClient->request('GET', $ref, [
                'headers' => $toGateway && $this->isConfigured() ? ['Authorization' => 'Bearer '.$this->token] : [],
                'timeout' => 60,
                'max_redirects' => 3,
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
    private function mediaRef(array $blob): ?string
    {
        foreach (['link', 'url', 'media_url', 'download_url'] as $k) {
            $v = $blob[$k] ?? null;
            if (is_string($v) && preg_match('#^https://#i', $v)) {
                return $v;
            }
        }
        $mediaId = (string) ($blob['id'] ?? '');

        return '' === $mediaId ? null : rtrim($this->base(), '/').'/media/'.rawurlencode($mediaId);
    }

    private static function digits(string $s): string
    {
        return preg_replace('/\D+/', '', explode('@', $s)[0]) ?? '';
    }

    private function truthy(mixed $v): bool
    {
        return true === $v || 1 === $v || (is_string($v) && in_array(strtolower($v), ['true', '1', 'yes'], true));
    }
}
