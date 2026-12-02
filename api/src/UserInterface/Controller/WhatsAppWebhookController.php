<?php

declare(strict_types=1);

namespace App\UserInterface\Controller;

use App\Application\Messaging\MessagingInbox;
use App\Infrastructure\Messaging\WhapiClient;
use Psr\Cache\CacheItemPoolInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Webhook Whapi.Cloud. À configurer dans Whapi : https://<api>/api/v1/webhooks/whapi?secret=<WHAPI_WEBHOOK_SECRET>
 * Le contenu des messages n'est pas journalisé (minimisation des données).
 */
final class WhatsAppWebhookController
{
    public function __construct(
        private readonly WhapiClient $whapi,
        private readonly MessagingInbox $inbox,
        private readonly CacheItemPoolInterface $cache,
        #[Autowire('%env(default::WHAPI_WEBHOOK_SECRET)%')]
        private readonly ?string $secret = null,
        #[Autowire('%env(bool:default:whatsapp_allow_groups:WHATSAPP_ALLOW_GROUPS)%')]
        private readonly bool $allowGroups = false,
    ) {
    }

    #[Route('/api/v1/webhooks/whapi', name: 'api_v1_webhook_whapi', methods: ['POST'])]
    public function __invoke(Request $request): Response
    {
        $expected = trim((string) $this->secret);
        $given = (string) ($request->query->get('secret') ?? $request->headers->get('X-Webhook-Secret', ''));
        if ('' === $expected || !hash_equals($expected, $given)) {
            return new JsonResponse(['error' => 'secret invalide'], Response::HTTP_UNAUTHORIZED);
        }

        try {
            $payload = $request->toArray();
        } catch (\Throwable) {
            return new JsonResponse(['status' => 'ignored']);
        }

        $queued = 0;
        foreach ($this->whapi->parse($payload) as $msg) {
            if ($msg->isGroup && !$this->allowGroups) {
                continue;
            }
            // Whapi peut renvoyer le même message (reprises) : une seule réponse par identifiant.
            $item = $this->cache->getItem('wa_msg_'.hash('sha256', $msg->messageId));
            if ($item->isHit()) {
                continue;
            }
            $item->set(1);
            $item->expiresAfter(86400);
            $this->cache->save($item);
            $this->inbox->push($msg);
            ++$queued;
        }

        return new JsonResponse(['status' => 'ok', 'queued' => $queued]);
    }
}
