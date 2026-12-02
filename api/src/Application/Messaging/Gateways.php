<?php

declare(strict_types=1);

namespace App\Application\Messaging;

use App\Infrastructure\Messaging\TelegramClient;
use App\Infrastructure\Messaging\WhapiClient;

/** Choix du canal d'envoi selon l'origine du message. */
final class Gateways
{
    public function __construct(
        private readonly WhapiClient $whatsapp,
        private readonly TelegramClient $telegram,
    ) {
    }

    public function for(string $channel): MessagingGateway
    {
        return 'telegram' === $channel ? $this->telegram : $this->whatsapp;
    }
}
