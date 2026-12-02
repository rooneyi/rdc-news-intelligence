<?php

declare(strict_types=1);

namespace App\Tests\Unit\Messaging;

use App\Application\Messaging\GroupPolicy;
use App\Infrastructure\Messaging\InboundMessage;
use PHPUnit\Framework\TestCase;

final class GroupPolicyTest extends TestCase
{
    private const RUMOUR = 'Transférez vite : les rebelles du M23 sont entrés à Uvira cette nuit, fuyez !';

    private static function msg(bool $group = true, string $kind = 'text', bool $forwarded = false, bool $mention = false, bool $replyBot = false): InboundMessage
    {
        return new InboundMessage('c', 'm', $kind, null, null, null, $group, null, 'whatsapp', $mention, $replyBot, $forwarded);
    }

    public function testPrivateChatsAlwaysAnswered(): void
    {
        self::assertSame(GroupPolicy::PRIVATE, GroupPolicy::decide(self::msg(group: false), 'bonjour', false));
    }

    public function testGroupChatterIsIgnored(): void
    {
        self::assertNull(GroupPolicy::decide(self::msg(), 'On se retrouve à 18 h au marché ?', true));
        self::assertNull(GroupPolicy::decide(self::msg(), self::RUMOUR, true), 'non transféré : pas de réaction spontanée');
    }

    public function testExplicitRequestsInGroups(): void
    {
        self::assertSame(GroupPolicy::MENTION, GroupPolicy::decide(self::msg(mention: true), 'vrai ?', false));
        self::assertSame(GroupPolicy::REPLY, GroupPolicy::decide(self::msg(replyBot: true), 'et à Goma ?', false));
        self::assertSame(GroupPolicy::COMMAND, GroupPolicy::decide(self::msg(), '/verifier@RdcNewsBot', false));
        self::assertSame(GroupPolicy::COMMAND, GroupPolicy::decide(self::msg(), '!vrai', false));
        self::assertSame('verifier', GroupPolicy::command('#Vérifier ceci'));
        self::assertNull(GroupPolicy::command('/inconnu'));
    }

    public function testForwardedRdcRumoursCheckedOnlyWhenEnabled(): void
    {
        self::assertSame(GroupPolicy::FORWARDED, GroupPolicy::decide(self::msg(forwarded: true), self::RUMOUR, true));
        self::assertNull(GroupPolicy::decide(self::msg(forwarded: true), self::RUMOUR, false));
        self::assertNull(GroupPolicy::decide(self::msg(forwarded: true), 'Joyeux anniversaire à notre cher frère, que Dieu te bénisse !', true));
        self::assertSame(GroupPolicy::FORWARDED, GroupPolicy::decide(self::msg(kind: 'image', forwarded: true), '', true), 'image : décidé après lecture');
    }

    public function testRdcDetection(): void
    {
        self::assertTrue(GroupPolicy::looksLikeRdcClaim('Alerte choléra : 40 morts signalés à Kalemie selon un infirmier'));
        self::assertTrue(GroupPolicy::looksLikeRdcClaim('La situation se dégrade au Nord Kivu, les écoles sont fermées partout'));
        self::assertFalse(GroupPolicy::looksLikeRdcClaim('Goma demain ?'), 'trop court');
    }
}
