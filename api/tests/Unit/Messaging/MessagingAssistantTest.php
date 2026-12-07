<?php

declare(strict_types=1);

namespace App\Tests\Unit\Messaging;

use App\Application\Messaging\ClaimCoverage;
use App\Application\Messaging\Gateways;
use App\Application\Messaging\MessagingAssistant;
use App\Application\Veille\DigestBuilder;
use App\Domain\Article\Article;
use App\Domain\Check\CheckRequest;
use App\Domain\Check\CheckStore;
use App\Domain\Port\MlClientInterface;
use App\Domain\Veille\WatchRule;
use App\Domain\Veille\WatchRuleRepository;
use App\Infrastructure\Messaging\InboundMessage;
use App\Infrastructure\Messaging\TelegramClient;
use App\Infrastructure\Messaging\WhapiClient;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\RateLimiter\RateLimiterFactory;
use Symfony\Component\RateLimiter\Storage\InMemoryStorage;

final class MessagingAssistantTest extends TestCase
{
    /** @var list<array{url: string, body: array<string, mixed>}> */
    private array $sent = [];
    /** @var list<string> */
    private array $typing = [];
    private FakeMl $ml;
    private FakeCoverage $coverage;
    private ArrayAdapter $cache;

    protected function setUp(): void
    {
        $this->sent = [];
        $this->typing = [];
        $this->ml = new FakeMl();
        $this->coverage = new FakeCoverage();
        $this->cache = new ArrayAdapter();
    }

    private function assistant(bool $auto = true, bool $llm = false): MessagingAssistant
    {
        $http = new MockHttpClient(function (string $method, string $url, array $options): MockResponse {
            if (str_contains($url, '/media/') || str_contains($url, '/file/bot')) {
                return new MockResponse('IMAGEBYTES');
            }
            if (str_contains($url, '/getFile')) {
                return new MockResponse(json_encode(['ok' => true, 'result' => ['file_path' => 'photos/p.jpg', 'file_size' => 10]]));
            }
            if (str_contains($url, '/presences/') || str_contains($url, '/sendChatAction')) {
                $this->typing[] = $url;

                return new MockResponse(json_encode(['ok' => true]));
            }
            $this->sent[] = ['url' => $url, 'body' => json_decode((string) ($options['body'] ?? '{}'), true) ?: []];

            return new MockResponse(json_encode(['ok' => true, 'sent' => true]));
        });
        $gateways = new Gateways(
            new WhapiClient($http, new NullLogger(), 'tok', null, '243810000000'),
            new TelegramClient($http, new NullLogger(), new ArrayAdapter(), 'tok', 'RdcNewsBot'),
        );
        $limit = static fn (string $id, int $n): RateLimiterFactory => new RateLimiterFactory(['id' => $id, 'policy' => 'sliding_window', 'limit' => $n, 'interval' => '10 minutes'], new InMemoryStorage());

        return new MessagingAssistant(
            $gateways,
            $this->ml,
            $this->coverage,
            new FakeRules(),
            (new \ReflectionClass(DigestBuilder::class))->newInstanceWithoutConstructor(),
            (new \ReflectionClass(\App\Application\Veille\VeilleNotes::class))->newInstanceWithoutConstructor(),
            new FakeChecks(),
            new NullLogger(),
            $this->cache,
            $limit('a', 50),
            $limit('b', 3),
            $auto,
            $llm,
        );
    }

    public function testGroupChatterGetsNoReply(): void
    {
        $this->assistant()->handle(new InboundMessage('g@g.us', 'm1', 'text', 'On mange où ce soir ?', isGroup: true));

        self::assertSame([], $this->sent);
        self::assertSame([], $this->coverage->claims);
    }

    public function testMentionOnAQuotedRumourChecksTheRumourAndRepliesToIt(): void
    {
        $this->assistant()->handle(new InboundMessage(
            'g@g.us', 'm2', 'text', '@243810000000 vrai ?', isGroup: true, mentionsBot: true,
            quotedId: 'm1', quotedKind: 'text', quotedText: 'Les écoles de Goma ferment demain sur ordre du gouverneur',
        ));

        self::assertSame(['Les écoles de Goma ferment demain sur ordre du gouverneur'], $this->coverage->claims);
        self::assertCount(1, $this->sent);
        self::assertSame('m1', $this->sent[0]['body']['quoted'] ?? null, 'la réponse cite la rumeur');
        self::assertStringContainsString('pas une décision officielle', $this->sent[0]['body']['body']);
        self::assertStringContainsString('Radio Okapi', $this->sent[0]['body']['body']);
    }

    public function testScreenshotIsReadThenChecked(): void
    {
        $this->ml->ocrText = "COMMUNIQUÉ OFFICIEL\nLe ministère annonce la fermeture des frontières avec l’Ouganda dès lundi";
        $this->assistant()->handle(new InboundMessage('243999@s.whatsapp.net', 'm3', 'image', null, 'https://gate.whapi.cloud/media/x'));

        self::assertCount(1, $this->coverage->claims);
        self::assertStringContainsString('fermeture des frontières', $this->coverage->claims[0]);
        self::assertStringContainsString('Texte lu sur l’image', $this->sent[0]['body']['body']);
    }

    public function testPhotoWithoutTextGetsAnHonestAnswer(): void
    {
        $this->ml->ocrText = '|| ~ .';
        $this->assistant()->handle(new InboundMessage('243999@s.whatsapp.net', 'm4', 'image', null, 'https://gate.whapi.cloud/media/y'));

        self::assertSame([], $this->coverage->claims);
        self::assertStringContainsString('pas l’origine d’une photo', $this->sent[0]['body']['body']);
    }

    public function testForwardedRumourInGroupCheckedSpontaneouslyOnlyWithSources(): void
    {
        $rumour = 'Transférez : épidémie de choléra à Kalemie, 200 morts cachés par les autorités';
        $this->assistant()->handle(new InboundMessage('g@g.us', 'm5', 'text', $rumour, isGroup: true, forwarded: true));
        self::assertCount(1, $this->sent);
        self::assertStringContainsString('Message transféré', $this->sent[0]['body']['body']);
        self::assertSame('m5', $this->sent[0]['body']['quoted']);

        $this->sent = [];
        $this->coverage->found = false;
        $this->assistant()->handle(new InboundMessage('g@g.us', 'm6', 'text', $rumour, isGroup: true, forwarded: true));
        self::assertSame([], $this->sent, 'aucun article : silence dans le groupe');

        $this->assistant(auto: false)->handle(new InboundMessage('g@g.us', 'm7', 'text', $rumour, isGroup: true, forwarded: true));
        self::assertSame([], $this->sent, 'option désactivée');
    }

    public function testForwardedImageWithoutRdcTextStaysSilent(): void
    {
        $this->ml->ocrText = 'Bonne fête des mères à toutes les mamans du monde entier';
        $this->assistant()->handle(new InboundMessage('g@g.us', 'm8', 'image', null, 'https://gate.whapi.cloud/media/z', isGroup: true, forwarded: true));

        self::assertSame([], $this->sent);
    }

    public function testTelegramCommandInGroupAndAlertSubscription(): void
    {
        $a = $this->assistant();
        $a->handle(new InboundMessage('-100', '10', 'text', '/verifier@RdcNewsBot Ebola est revenu à Beni ?', isGroup: true, channel: 'telegram'));
        self::assertSame(['Ebola est revenu à Beni ?'], $this->coverage->claims);
        self::assertStringContainsString('/sendMessage', $this->sent[0]['url']);
        self::assertSame(10, $this->sent[0]['body']['reply_parameters']['message_id'] ?? null);

        $a->handle(new InboundMessage('42', '11', 'text', 'SUIVRE Goma sécurité', channel: 'telegram'));
        self::assertStringContainsString('Alerte créée', $this->sent[1]['body']['text']);
    }

    public function testVoiceIsTranscribedThenChecked(): void
    {
        $this->assistant()->handle(new InboundMessage('42', '12', 'voice', null, 'file-voice', 'audio/ogg', channel: 'telegram'));

        self::assertSame(['Est-ce que les cours reprennent lundi à Bunia ?'], $this->coverage->claims);
        self::assertStringContainsString('J’ai compris', $this->sent[0]['body']['text']);
    }

    public function testSourcesComeFirstThenTheAiSummaryAsASecondMessage(): void
    {
        $this->assistant(llm: true)->handle(new InboundMessage('42', '20', 'text', 'Les écoles de Goma ferment demain', channel: 'telegram'));
        self::assertCount(2, $this->sent);
        self::assertStringContainsString('Radio Okapi', $this->sent[0]['body']['text'], 'la réponse rapide part d’abord');
        self::assertStringNotContainsString('résumé IA', $this->sent[0]['body']['text']);
        self::assertStringContainsString('En bref (résumé IA des articles)', $this->sent[1]['body']['text']);
        self::assertStringContainsString('Synthèse story', $this->sent[1]['body']['text']);
        self::assertNotEmpty($this->typing, 'indicateur « en train d’écrire »');

        $this->sent = [];
        $this->coverage->found = false;
        $this->assistant(llm: true)->handle(new InboundMessage('42', '21', 'text', 'Une rumeur inconnue de tous', channel: 'telegram'));
        self::assertCount(1, $this->sent, 'pas de résumé sans article');
    }

    public function testWhatsappAnswerIsShortAndBold(): void
    {
        $this->assistant()->handle(new InboundMessage('243999@s.whatsapp.net', '22', 'text', 'Les écoles de Goma ferment demain'));
        $body = $this->sent[0]['body']['body'];
        self::assertMatchesRegularExpression('/^[❌✅🧾🟡⏳⛔] \*/u', $body, 'le verdict d’abord, en gras');
        self::assertLessThan(900, mb_strlen($body));
    }

    public function testAnswersInSwahiliWhenAskedInSwahili(): void
    {
        $this->assistant()->handle(new InboundMessage('42', '30', 'text', 'Ni kweli shule za Goma zimefungwa ?', channel: 'telegram'));
        $text = $this->sent[0]['body']['text'];
        self::assertStringContainsString('Soma', $text);
        self::assertStringContainsString('si uamuzi rasmi', $text);
    }

    public function testFeedbackAfterAnAnswerIsRecorded(): void
    {
        FakeChecks::$feedback = [];
        $a = $this->assistant();
        $a->handle(new InboundMessage('42', '40', 'text', 'Les écoles de Goma ferment demain', channel: 'telegram'));
        self::assertStringContainsString('Répondez 1 (oui) ou 2 (non)', $this->sent[0]['body']['text']);

        $a->handle(new InboundMessage('42', '41', 'text', '2', channel: 'telegram'));
        self::assertSame([7 => false], FakeChecks::$feedback);
        self::assertStringContainsString('vos retours servent', $this->sent[1]['body']['text']);
        self::assertCount(1, $this->coverage->claims, '« 2 » n’est pas vérifié comme une rumeur');

        // Sans réponse récente, « 1 » est un message comme un autre.
        $a->handle(new InboundMessage('99', '42', 'text', '1', channel: 'telegram'));
        self::assertSame([7 => false], FakeChecks::$feedback);
    }

    public function testFollowUpReusesThePreviousTopic(): void
    {
        $a = $this->assistant();
        $a->handle(new InboundMessage('42', '31', 'text', 'Les écoles de Goma sont fermées ?', channel: 'telegram'));
        $a->handle(new InboundMessage('42', '32', 'text', 'et à Bukavu ?', channel: 'telegram'));
        self::assertSame('Les écoles de Goma sont fermées ? — et à Bukavu ?', $this->coverage->claims[1]);

        // Un autre chat n'hérite pas du sujet.
        $a->handle(new InboundMessage('99', '33', 'text', 'et à Bukavu ?', channel: 'telegram'));
        self::assertSame('et à Bukavu ?', $this->coverage->claims[2]);
    }

    public function testHelpInEnglish(): void
    {
        $this->assistant()->handle(new InboundMessage('42', '34', 'text', 'help', channel: 'telegram'));
        self::assertStringContainsString('Send the information to check', $this->sent[0]['body']['text']);
    }

    public function testShortAsks(): void
    {
        self::assertTrue(MessagingAssistant::isShortAsk('c’est vrai ?'));
        self::assertTrue(MessagingAssistant::isShortAsk('ni kweli'));
        self::assertTrue(MessagingAssistant::isShortAsk(''));
        self::assertFalse(MessagingAssistant::isShortAsk('Je voudrais savoir ce qui se passe réellement à Kisangani depuis hier'));
    }
}

final class FakeMl implements MlClientInterface
{
    /** @var list<string> */
    public array $queries = [];
    public string $ocrText = '';
    /** @var list<array<string, string>> */
    public array $sources = [['title' => 'Radio Okapi : article', 'url' => 'https://www.radiookapi.net/x', 'published_at' => '2026-12-01']];

    public function streamCheck(string $query, int $topK = 5, string $channel = 'web', array $provinces = [], array $themes = []): Response
    {
        return new Response();
    }

    public function indexArticle(Article $article): array
    {
        return [];
    }

    public function generate(string $query, int $topK = 3, string $channel = 'whatsapp', array $provinces = [], array $themes = []): array
    {
        $this->queries[] = $query;

        return ['summary' => 'Deux médias en parlent.', 'sources' => $this->sources];
    }

    public function enrich(string $title, string $content = '', bool $isQuery = false): array
    {
        return ['lang' => preg_match('/\b(habari|ni kweli|shule|imefungwa)\b/u', $title) ? 'sw' : (preg_match('/\b(the|is|true)\b/', $title) ? 'en' : 'fr')];
    }

    public function summarize(string $mode, array $items, string $lang = 'fr', string $scope = '', int $days = 7): array
    {
        return ['text' => 'Synthèse '.$mode, 'lang' => $lang];
    }

    public function claimMatch(string $claim, array $items): ?array
    {
        return null;
    }

    public function embed(string $text): array
    {
        return [];
    }

    public function transcribe(string $audio, string $filename = 'voice.ogg', ?string $languageHint = null): array
    {
        return ['text' => 'Est-ce que les cours reprennent lundi à Bunia ?', 'language' => 'fr', 'language_probability' => 0.9];
    }

    public function ocr(string $image, string $filename = 'image.jpg'): array
    {
        return ['text' => $this->ocrText];
    }
}

final class FakeRules implements WatchRuleRepository
{
    /** @var list<WatchRule> */
    private array $rules = [];

    public function save(WatchRule $rule): WatchRule
    {
        $this->rules[] = $rule;

        return $rule;
    }

    public function find(int $id): ?WatchRule
    {
        return null;
    }

    public function all(): array
    {
        return $this->rules;
    }

    public function active(): array
    {
        return $this->rules;
    }

    public function byTarget(string $channel, string $target): array
    {
        return [];
    }

    public function delete(int $id): void
    {
    }
}

final class FakeChecks implements CheckStore
{
    public function save(CheckRequest $check): CheckRequest
    {
        $r = new \ReflectionProperty($check, 'id');
        $r->setValue($check, 7);

        return $check;
    }

    public function countAll(): int
    {
        return 0;
    }

    public function latest(int $limit = 20): array
    {
        return [];
    }

    public function annotate(int $id, ?string $chatHash, ?string $lang, ?string $coverage): void
    {
    }

    /** @var array<int, bool> */
    public static array $feedback = [];

    public function feedback(int $id, bool $helpful): void
    {
        self::$feedback[$id] = $helpful;
    }
}

final class FakeCoverage implements ClaimCoverage
{
    /** @var list<string> */
    public array $claims = [];
    public bool $found = true;

    public function forClaim(string $claim): array
    {
        $this->claims[] = $claim;
        if (!$this->found) {
            return ['matches' => [], 'confidence' => null, 'searched' => true, 'sourcesTracked' => 35];
        }
        $article = Article::create(
            'Goma : les écoles restent ouvertes, précise le gouverneur',
            str_repeat('Texte. ', 30),
            'radiookapi',
            'https://www.radiookapi.net/x',
            publishedAt: (new \DateTimeImmutable('-2 days'))->format(DATE_ATOM),
        );

        return [
            'matches' => [['article' => $article, 'similarity' => 0.71]],
            'confidence' => ['label' => 'Recoupé', 'summary' => '2 médias distincts rapportent ce fait.', 'sources' => [['name' => 'Radio Okapi'], ['name' => 'Actualite.cd']]],
            'searched' => true,
            'sourcesTracked' => 35,
        ];
    }

    public function sourceNames(): array
    {
        return ['radiookapi' => 'Radio Okapi'];
    }
}
