<?php

declare(strict_types=1);

namespace App\Infrastructure\Veille;

use App\Domain\Veille\Notifier;
use App\Infrastructure\Messaging\TelegramClient;
use App\Infrastructure\Messaging\WhapiClient;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * Envoie les alertes : WhatsApp (Whapi), Telegram ou webhook HTTPS.
 * Le webhook reçoit {"text": "...", "alert": {...}} : compatible Slack, Teams (connecteur), n8n, Zapier.
 */
final class ChannelNotifier implements Notifier
{
    public function __construct(
        private readonly WhapiClient $whapi,
        private readonly TelegramClient $telegram,
        private readonly HttpClientInterface $httpClient,
    ) {
    }

    public function send(string $channel, string $target, string $text, array $payload = []): bool
    {
        if ('whatsapp' === $channel) {
            return $this->whapi->sendText($target, $text);
        }
        if ('telegram' === $channel) {
            // Texte brut : les *gras* WhatsApp n'ont pas de sens sur Telegram sans parse_mode.
            return $this->telegram->sendText($target, str_replace('*', '', $text));
        }
        if ('webhook' === $channel) {
            try {
                $r = $this->httpClient->request('POST', $target, [
                    'json' => ['text' => $text, 'alert' => $payload],
                    'timeout' => 15,
                ]);

                return $r->getStatusCode() < 300;
            } catch (\Throwable) {
                return false;
            }
        }

        return false;
    }
}
