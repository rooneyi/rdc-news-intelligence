<?php

declare(strict_types=1);

namespace App\Domain\Veille;

interface Notifier
{
    /** @return bool true si le message a été accepté par le canal */
    public function send(string $channel, string $target, string $text, array $payload = []): bool;
}
