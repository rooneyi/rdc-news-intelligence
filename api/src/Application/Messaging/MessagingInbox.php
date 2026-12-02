<?php

declare(strict_types=1);

namespace App\Application\Messaging;

use App\Infrastructure\Messaging\InboundMessage;
use Psr\Log\LoggerInterface;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpKernel\KernelEvents;

/**
 * File en mémoire : le webhook répond 200 tout de suite (Whapi, Telegram), puis les messages sont
 * traités après l'envoi de la réponse (kernel.terminate, effectif avec PHP-FPM).
 * Pour un gros volume, remplacer par Symfony Messenger (Redis/RabbitMQ) sans changer l'assistant.
 */
#[AsEventListener(event: KernelEvents::TERMINATE, method: 'flush')]
final class MessagingInbox
{
    /** @var list<InboundMessage> */
    private array $pending = [];

    public function __construct(
        private readonly MessagingAssistant $assistant,
        private readonly LoggerInterface $logger,
    ) {
    }

    public function push(InboundMessage $message): void
    {
        $this->pending[] = $message;
    }

    public function flush(): void
    {
        if ([] === $this->pending) {
            return;
        }
        if (function_exists('set_time_limit')) {
            @set_time_limit(600);
        }
        $batch = $this->pending;
        $this->pending = [];
        foreach ($batch as $msg) {
            try {
                $this->assistant->handle($msg);
            } catch (\Throwable $e) {
                $this->logger->error('[Messagerie] traitement en échec', ['error' => $e->getMessage(), 'kind' => $msg->kind, 'channel' => $msg->channel]);
            }
        }
    }
}
