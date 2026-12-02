<?php

declare(strict_types=1);

namespace App\UserInterface\Controller;

use App\Application\Messaging\MessagingInbox;
use App\Infrastructure\Messaging\TelegramClient;
use Psr\Cache\CacheItemPoolInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Webhook du bot Telegram, enregistré par « php bin/console app:telegram:webhook ».
 * Telegram signe chaque appel avec l'en-tête X-Telegram-Bot-Api-Secret-Token (TELEGRAM_WEBHOOK_SECRET).
 * Le contenu des messages n'est pas journalisé (minimisation des données).
 */
final class TelegramWebhookController
{
    public function __construct(
        private readonly TelegramClient $telegram,
        private readonly MessagingInbox $inbox,
        private readonly CacheItemPoolInterface $cache,
        #[Autowire('%env(default::TELEGRAM_WEBHOOK_SECRET)%')]
        private readonly ?string $secret = null,
    ) {
    }

    #[Route('/api/v1/webhooks/telegram', name: 'api_v1_webhook_telegram', methods: ['POST'])]
    public function __invoke(Request $request): Response
    {
        $expected = trim((string) $this->secret);
        $given = (string) $request->headers->get('X-Telegram-Bot-Api-Secret-Token', '');
        if ('' === $expected || !hash_equals($expected, $given)) {
            return new JsonResponse(['error' => 'secret invalide'], Response::HTTP_UNAUTHORIZED);
        }
        try {
            $update = $request->toArray();
        } catch (\Throwable) {
            return new JsonResponse(['status' => 'ignored']);
        }

        // Telegram renvoie une mise à jour tant qu'elle n'est pas acquittée : une seule prise en charge.
        $updateId = (string) ($update['update_id'] ?? '');
        if ('' !== $updateId) {
            $item = $this->cache->getItem('tg_update_'.hash('sha256', $updateId));
            if ($item->isHit()) {
                return new JsonResponse(['status' => 'duplicate']);
            }
            $item->set(1);
            $item->expiresAfter(86400);
            $this->cache->save($item);
        }

        $msg = $this->telegram->parse($update);
        if (null !== $msg) {
            $this->inbox->push($msg);
        }

        return new JsonResponse(['status' => 'ok']);
    }
}
