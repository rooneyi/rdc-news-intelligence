<?php

declare(strict_types=1);

namespace App\Infrastructure\Messaging;

use App\Application\Messaging\MessagingGateway;
use Psr\Cache\CacheItemPoolInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * Client de l'API Bot Telegram : lecture des mises à jour (webhook), envoi, téléchargement des médias.
 * Dans les groupes, désactiver le « privacy mode » (@BotFather → /setprivacy → Disable) pour que le bot
 * voie les messages transférés ; sinon il ne voit que les mentions, les réponses et les commandes.
 */
final class TelegramClient implements MessagingGateway
{
    private const API = 'https://api.telegram.org';

    public function __construct(
        private readonly HttpClientInterface $httpClient,
        private readonly LoggerInterface $logger,
        private readonly CacheItemPoolInterface $cache,
        #[Autowire('%env(default::TELEGRAM_BOT_TOKEN)%')]
        private readonly ?string $token = null,
        /** Nom du bot sans « @ » ; sinon demandé à Telegram (getMe) et mis en cache. */
        #[Autowire('%env(default::TELEGRAM_BOT_USERNAME)%')]
        private readonly ?string $username = null,
    ) {
    }

    public function channel(): string
    {
        return 'telegram';
    }

    public function isConfigured(): bool
    {
        return '' !== trim((string) $this->token);
    }

    /**
     * Une mise à jour Telegram → zéro ou un message.
     *
     * @param array<string, mixed> $update
     */
    public function parse(array $update, ?string $botUsername = null): ?InboundMessage
    {
        $m = $update['message'] ?? null;
        if (!is_array($m) || !is_array($m['chat'] ?? null)) {
            return null;
        }
        if (true === ($m['from']['is_bot'] ?? false)) {
            return null;
        }
        $bot = strtolower(ltrim((string) ($botUsername ?? $this->botUsername()), '@'));
        $chatType = (string) ($m['chat']['type'] ?? 'private');
        $text = (string) ($m['text'] ?? $m['caption'] ?? '');
        $entities = is_array($m['entities'] ?? null) ? $m['entities'] : (is_array($m['caption_entities'] ?? null) ? $m['caption_entities'] : []);

        $kind = 'other';
        $mediaRef = null;
        $mime = null;
        if (isset($m['photo']) && is_array($m['photo']) && [] !== $m['photo']) {
            $kind = 'image';
            $mediaRef = self::largestPhoto($m['photo']);
            $mime = 'image/jpeg';
        } elseif (is_array($m['document'] ?? null) && str_starts_with((string) ($m['document']['mime_type'] ?? ''), 'image/')) {
            $kind = 'image';
            $mediaRef = (string) ($m['document']['file_id'] ?? '') ?: null;
            $mime = (string) $m['document']['mime_type'];
        } elseif (is_array($m['voice'] ?? null) || is_array($m['audio'] ?? null)) {
            $kind = 'voice';
            $blob = is_array($m['voice'] ?? null) ? $m['voice'] : $m['audio'];
            $mediaRef = (string) ($blob['file_id'] ?? '') ?: null;
            $mime = (string) ($blob['mime_type'] ?? 'audio/ogg');
        } elseif ('' !== trim($text)) {
            $kind = 'text';
        }
        if ('other' === $kind) {
            return null;
        }

        $mentionsBot = false;
        foreach ($entities as $e) {
            $type = (string) ($e['type'] ?? '');
            $piece = mb_substr($text, (int) ($e['offset'] ?? 0), (int) ($e['length'] ?? 0));
            if ('' !== $bot && in_array($type, ['mention', 'bot_command'], true) && str_contains(strtolower($piece), '@'.$bot)) {
                $mentionsBot = true;
            }
            if ('text_mention' === $type && $bot === strtolower((string) ($e['user']['username'] ?? ''))) {
                $mentionsBot = true;
            }
        }

        $reply = is_array($m['reply_to_message'] ?? null) ? $m['reply_to_message'] : null;
        $quotedText = null;
        $quotedMedia = null;
        $quotedKind = null;
        if (null !== $reply) {
            $quotedText = trim((string) ($reply['text'] ?? $reply['caption'] ?? '')) ?: null;
            $quotedKind = isset($reply['photo']) ? 'image' : (isset($reply['voice']) ? 'voice' : 'text');
            if ('image' === $quotedKind && is_array($reply['photo'])) {
                $quotedMedia = self::largestPhoto($reply['photo']);
            }
        }
        $repliesToBot = null !== $reply && true === ($reply['from']['is_bot'] ?? false)
            && ('' === $bot || $bot === strtolower((string) ($reply['from']['username'] ?? '')));

        return new InboundMessage(
            chatId: (string) $m['chat']['id'],
            messageId: (string) ($m['message_id'] ?? ''),
            kind: $kind,
            text: '' === trim($text) ? null : trim($text),
            mediaRef: $mediaRef,
            mediaMime: $mime,
            isGroup: in_array($chatType, ['group', 'supergroup'], true),
            senderName: isset($m['from']['first_name']) ? (string) $m['from']['first_name'] : null,
            channel: 'telegram',
            mentionsBot: $mentionsBot,
            repliesToBot: $repliesToBot,
            forwarded: isset($m['forward_origin']) || isset($m['forward_from']) || isset($m['forward_from_chat']) || isset($m['forward_sender_name']),
            forwardScore: 0,
            quotedId: null !== $reply ? (string) ($reply['message_id'] ?? '') : null,
            quotedKind: $quotedKind,
            quotedText: $quotedText,
            quotedMediaRef: $quotedMedia,
        );
    }

    /** Retire « @bot » et le suffixe des commandes (« /verifier@bot » → « /verifier »). */
    public function stripMention(string $text): string
    {
        $bot = $this->botUsername();

        return '' === $bot ? $text : trim((string) preg_replace('/@'.preg_quote($bot, '/').'\b/i', '', $text));
    }

    public function typing(string $chatId): void
    {
        if ($this->isConfigured()) {
            $this->call('sendChatAction', ['chat_id' => $chatId, 'action' => 'typing']);
        }
    }

    public function sendText(string $chatId, string $body, ?string $replyToId = null): bool
    {
        if (!$this->isConfigured()) {
            $this->logger->error('[Telegram] TELEGRAM_BOT_TOKEN manquant, message non envoyé');

            return false;
        }
        $json = [
            'chat_id' => $chatId,
            'text' => mb_substr($body, 0, 4000),
            'link_preview_options' => ['is_disabled' => true],
        ];
        if (null !== $replyToId && '' !== $replyToId) {
            $json['reply_parameters'] = ['message_id' => (int) $replyToId, 'allow_sending_without_reply' => true];
        }
        $res = $this->call('sendMessage', $json);

        return true === ($res['ok'] ?? false);
    }

    public function fetchMedia(string $ref, int $maxBytes = 8_000_000): ?string
    {
        $file = $this->call('getFile', ['file_id' => $ref]);
        $path = $file['result']['file_path'] ?? null;
        if (!is_string($path) || (int) ($file['result']['file_size'] ?? 0) > $maxBytes) {
            return null;
        }
        try {
            $response = $this->httpClient->request('GET', self::API.'/file/bot'.$this->token.'/'.$path, ['timeout' => 60]);
            if ($response->getStatusCode() >= 400) {
                return null;
            }
            $content = $response->getContent(false);

            return '' === $content || strlen($content) > $maxBytes ? null : $content;
        } catch (\Throwable) {
            return null;
        }
    }

    public function botUsername(): string
    {
        $configured = ltrim(trim((string) $this->username), '@');
        if ('' !== $configured || !$this->isConfigured()) {
            return strtolower($configured);
        }
        $item = $this->cache->getItem('telegram_bot_username');
        if ($item->isHit()) {
            return (string) $item->get();
        }
        $me = $this->call('getMe', []);
        $name = strtolower((string) ($me['result']['username'] ?? ''));
        if ('' !== $name) {
            $item->set($name);
            $item->expiresAfter(86400);
            $this->cache->save($item);
        }

        return $name;
    }

    /**
     * @param array<string, mixed> $json
     *
     * @return array<string, mixed>
     */
    public function call(string $method, array $json): array
    {
        if (!$this->isConfigured()) {
            return ['ok' => false, 'description' => 'TELEGRAM_BOT_TOKEN manquant'];
        }
        try {
            $response = $this->httpClient->request('POST', self::API.'/bot'.$this->token.'/'.$method, ['json' => $json, 'timeout' => 30]);
            $data = $response->toArray(false);
            if (true !== ($data['ok'] ?? false)) {
                $this->logger->warning('[Telegram] appel refusé', ['method' => $method, 'description' => $data['description'] ?? null]);
            }

            return $data;
        } catch (\Throwable $e) {
            // Le message d'erreur peut contenir l'URL, donc le jeton : on ne le journalise pas.
            $this->logger->error('[Telegram] appel impossible', ['method' => $method]);

            return ['ok' => false, 'description' => 'réseau'];
        }
    }

    /** @param list<array<string, mixed>> $sizes */
    private static function largestPhoto(array $sizes): ?string
    {
        $best = null;
        $bestArea = -1;
        foreach ($sizes as $s) {
            $area = (int) ($s['width'] ?? 0) * (int) ($s['height'] ?? 0);
            if ($area > $bestArea && isset($s['file_id'])) {
                $best = (string) $s['file_id'];
                $bestArea = $area;
            }
        }

        return $best;
    }
}
