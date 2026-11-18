<?php

declare(strict_types=1);

namespace App\Infrastructure\Messaging;

/** Message WhatsApp entrant normalisé. */
final readonly class InboundMessage
{
    public function __construct(
        public string $chatId,
        public string $messageId,
        public string $kind, // text | voice | image | other
        public ?string $text = null,
        public ?string $mediaUrl = null,
        public ?string $mediaMime = null,
        public bool $isGroup = false,
        public ?string $senderName = null,
    ) {
    }
}
