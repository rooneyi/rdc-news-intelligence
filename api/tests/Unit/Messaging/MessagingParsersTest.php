<?php

declare(strict_types=1);

namespace App\Tests\Unit\Messaging;

use App\Infrastructure\Messaging\TelegramClient;
use App\Infrastructure\Messaging\WhapiClient;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\HttpClient\MockHttpClient;

final class MessagingParsersTest extends TestCase
{
    private function whapi(): WhapiClient
    {
        return new WhapiClient(new MockHttpClient(), new NullLogger(), 'tok', null, '243810000000');
    }

    public function testWhapiGroupReplyMentioningTheBotCarriesTheQuotedRumour(): void
    {
        [$m] = $this->whapi()->parse(['messages' => [[
            'id' => 'M2', 'from_me' => false, 'type' => 'text', 'chat_id' => '120363000@g.us', 'from_name' => 'Ami',
            'text' => ['body' => '@243810000000 c’est vrai ?'],
            'context' => [
                'mentions' => ['243810000000'],
                'quoted_id' => 'M1', 'quoted_author' => '243999000000', 'quoted_type' => 'text',
                'quoted_content' => ['body' => 'URGENT : le gouvernement ferme toutes les écoles de Goma demain'],
            ],
        ]]]);

        self::assertTrue($m->isGroup);
        self::assertTrue($m->mentionsBot);
        self::assertFalse($m->repliesToBot);
        self::assertSame('M1', $m->quotedId);
        self::assertStringContainsString('écoles de Goma', (string) $m->quotedText);
        self::assertSame('c’est vrai ?', $this->whapi()->stripMention((string) $m->text));
    }

    public function testWhapiForwardedImageAndOwnMessagesSkipped(): void
    {
        $out = $this->whapi()->parse(['messages' => [
            ['id' => 'X', 'from_me' => true, 'type' => 'text', 'chat_id' => '1@s.whatsapp.net', 'text' => ['body' => 'moi']],
            [
                'id' => 'I1', 'from_me' => false, 'type' => 'image', 'chat_id' => '120363000@g.us',
                'image' => ['id' => 'abc-123', 'mime_type' => 'image/jpeg', 'caption' => ''],
                'context' => ['forwarded' => true, 'forwarding_score' => 7],
            ],
        ]]);

        self::assertCount(1, $out);
        self::assertSame('image', $out[0]->kind);
        self::assertTrue($out[0]->forwarded);
        self::assertSame(7, $out[0]->forwardScore);
        self::assertSame('https://gate.whapi.cloud/media/abc-123', $out[0]->mediaRef);
        self::assertNull($out[0]->text);
    }

    public function testWhapiReplyToTheBot(): void
    {
        [$m] = $this->whapi()->parse(['messages' => [[
            'id' => 'M3', 'type' => 'text', 'chat_id' => '120363000@g.us', 'text' => ['body' => 'et à Bukavu ?'],
            'context' => ['quoted_id' => 'B1', 'quoted_author' => '243810000000@s.whatsapp.net', 'quoted_content' => ['body' => 'Synthèse…']],
        ]]]);

        self::assertTrue($m->repliesToBot);
    }

    public function testTelegramGroupReplyWithMentionAndPhoto(): void
    {
        $tg = new TelegramClient(new MockHttpClient(), new NullLogger(), new ArrayAdapter(), 'tok', 'RdcNewsBot');
        $m = $tg->parse(['update_id' => 1, 'message' => [
            'message_id' => 55,
            'chat' => ['id' => -100123, 'type' => 'supergroup'],
            'from' => ['id' => 9, 'is_bot' => false, 'first_name' => 'Amina'],
            'text' => '@RdcNewsBot vrai ?',
            'entities' => [['type' => 'mention', 'offset' => 0, 'length' => 11]],
            'reply_to_message' => [
                'message_id' => 54,
                'from' => ['id' => 7, 'is_bot' => false],
                'caption' => 'Communiqué officiel',
                'photo' => [['file_id' => 'small', 'width' => 90, 'height' => 90], ['file_id' => 'big', 'width' => 1280, 'height' => 960]],
            ],
        ]]);

        self::assertNotNull($m);
        self::assertSame('telegram', $m->channel);
        self::assertTrue($m->isGroup);
        self::assertTrue($m->mentionsBot);
        self::assertSame('54', $m->quotedId);
        self::assertSame('image', $m->quotedKind);
        self::assertSame('big', $m->quotedMediaRef);
        self::assertSame('vrai ?', $tg->stripMention((string) $m->text));
    }

    public function testTelegramForwardedVoiceInPrivateAndBotsIgnored(): void
    {
        $tg = new TelegramClient(new MockHttpClient(), new NullLogger(), new ArrayAdapter(), 'tok', 'RdcNewsBot');
        $m = $tg->parse(['message' => [
            'message_id' => 3, 'chat' => ['id' => 42, 'type' => 'private'], 'from' => ['is_bot' => false],
            'voice' => ['file_id' => 'v1', 'mime_type' => 'audio/ogg'], 'forward_origin' => ['type' => 'hidden_user'],
        ]]);
        self::assertSame('voice', $m?->kind);
        self::assertFalse((bool) $m?->isGroup);
        self::assertTrue((bool) $m?->forwarded);
        self::assertSame('v1', $m?->mediaRef);

        self::assertNull($tg->parse(['message' => ['message_id' => 4, 'chat' => ['id' => 1, 'type' => 'group'], 'from' => ['is_bot' => true], 'text' => 'bip']]));
        self::assertNull($tg->parse(['edited_message' => ['message_id' => 5]]));
    }
}
