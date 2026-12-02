<?php

declare(strict_types=1);

namespace App\Application\Messaging;

use App\Domain\Rdc\RdcCatalog;
use App\Infrastructure\Messaging\InboundMessage;

/**
 * Quand le bot répond-il ? En privé, toujours. Dans un groupe, seulement :
 *  - quand on le mentionne ou qu'on répond à l'un de ses messages ;
 *  - sur une commande (/verifier, !verifier, #vrai…) ;
 *  - de lui-même, sur un message TRANSFÉRÉ qui parle de la RDC (le circuit typique des rumeurs),
 *    si l'option est active. Le texte d'une image n'est connu qu'après lecture : l'assistant
 *    revérifie alors le lien avec la RDC et se tait sinon.
 * Les conversations ordinaires du groupe sont ignorées.
 */
final class GroupPolicy
{
    public const PRIVATE = 'private';
    public const MENTION = 'mention';
    public const REPLY = 'reply';
    public const COMMAND = 'command';
    public const FORWARDED = 'forwarded';

    private const COMMANDS = ['verifier', 'verif', 'check', 'vrai', 'faux', 'thibitisha', 'kweli', 'solo', 'aide', 'help', 'start', 'suivre', 'resume', 'stop'];

    /** Longueur minimale d'un message transféré pour une vérification spontanée. */
    public const MIN_AUTO_LENGTH = 40;

    public static function decide(InboundMessage $msg, string $text, bool $autoForwarded): ?string
    {
        if (!$msg->isGroup) {
            return self::PRIVATE;
        }
        if ($msg->mentionsBot) {
            return self::MENTION;
        }
        if ($msg->repliesToBot) {
            return self::REPLY;
        }
        if (null !== self::command($text)) {
            return self::COMMAND;
        }
        if ($autoForwarded && $msg->forwarded) {
            if ('image' === $msg->kind) {
                return self::FORWARDED;
            }
            if (in_array($msg->kind, ['text'], true) && self::looksLikeRdcClaim($text)) {
                return self::FORWARDED;
            }
        }

        return null;
    }

    /** « /verifier@bot … », « !vrai », « #verifier » → « verifier » ; sinon null. */
    public static function command(string $text): ?string
    {
        if (!preg_match('/^\s*[\/!#]([\p{L}]+)/u', $text, $m)) {
            return null;
        }
        $word = RdcCatalog::fold($m[1]);

        return in_array($word, self::COMMANDS, true) ? $word : null;
    }

    /** Texte assez long qui cite une province, une ville, un thème suivi ou la RDC elle-même. */
    public static function looksLikeRdcClaim(string $text): bool
    {
        if (mb_strlen(trim($text)) < self::MIN_AUTO_LENGTH) {
            return false;
        }
        $folded = RdcCatalog::fold($text);
        if (preg_match('/\b(rdc|drc|congo|kongo|fardc|monusco|m23|adf|wazalendo|ceni)\b/u', $folded)) {
            return true;
        }
        $words = preg_split('/[^\p{L}\p{N}]+/u', mb_strtolower($text), -1, PREG_SPLIT_NO_EMPTY) ?: [];
        foreach ($words as $i => $w) {
            if (mb_strlen($w) < 3) {
                continue;
            }
            if (null !== RdcCatalog::findProvince($w) || null !== RdcCatalog::findTheme($w)) {
                return true;
            }
            if (isset($words[$i + 1]) && null !== RdcCatalog::findProvince($w.' '.$words[$i + 1])) {
                return true;
            }
        }

        return false;
    }
}
