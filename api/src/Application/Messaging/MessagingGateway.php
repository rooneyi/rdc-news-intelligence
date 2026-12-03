<?php

declare(strict_types=1);

namespace App\Application\Messaging;

/** Un canal de messagerie : envoi de texte et téléchargement des médias reçus. */
interface MessagingGateway
{
    /** « whatsapp » ou « telegram ». */
    public function channel(): string;

    public function isConfigured(): bool;

    /** Envoie un texte, en réponse au message $replyToId si donné (bulle citée). */
    public function sendText(string $chatId, string $body, ?string $replyToId = null): bool;

    /** Indique « en train d'écrire… » pendant la recherche (sans effet si le canal ne répond pas). */
    public function typing(string $chatId): void;

    /** Retire la mention du bot d'un texte (« @bot vrai ? » → « vrai ? »). */
    public function stripMention(string $text): string;

    /** Contenu d'un média reçu (URL Whapi ou file_id Telegram), null si impossible ou trop gros. */
    public function fetchMedia(string $ref, int $maxBytes = 8_000_000): ?string;
}
