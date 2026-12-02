<?php

declare(strict_types=1);

namespace App\Infrastructure\Messaging;

/**
 * Message entrant normalisé (WhatsApp via Whapi, ou Telegram).
 *
 * mediaRef : URL (Whapi) ou file_id (Telegram) du média ; le client du canal sait le télécharger.
 * quoted*  : message auquel l'internaute répond (ex. il cite une rumeur et écrit « @bot vrai ? »).
 */
final readonly class InboundMessage
{
    public function __construct(
        public string $chatId,
        public string $messageId,
        public string $kind, // text | voice | image | other
        public ?string $text = null,
        public ?string $mediaRef = null,
        public ?string $mediaMime = null,
        public bool $isGroup = false,
        public ?string $senderName = null,
        public string $channel = 'whatsapp',
        public bool $mentionsBot = false,
        public bool $repliesToBot = false,
        public bool $forwarded = false,
        public int $forwardScore = 0,
        public ?string $quotedId = null,
        public ?string $quotedKind = null,
        public ?string $quotedText = null,
        public ?string $quotedMediaRef = null,
    ) {
    }

    public function hasQuote(): bool
    {
        return null !== $this->quotedId && (null !== $this->quotedText || null !== $this->quotedMediaRef);
    }
}
