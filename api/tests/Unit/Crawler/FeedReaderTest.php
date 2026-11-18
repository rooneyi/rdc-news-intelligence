<?php

declare(strict_types=1);

namespace App\Tests\Unit\Crawler;

use App\Crawler\FeedReader;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

final class FeedReaderTest extends TestCase
{
    private const RSS = <<<'XML'
        <?xml version="1.0" encoding="UTF-8"?>
        <rss version="2.0" xmlns:content="http://purl.org/rss/1.0/modules/content/">
          <channel>
            <title>Radio test</title>
            <item>
              <title>Bukavu : reprise des cours</title>
              <link>https://radio.test/bukavu-cours</link>
              <description>Court résumé.</description>
              <content:encoded><![CDATA[<p>Les écoles de Bukavu rouvrent après deux semaines de grève des enseignants.</p>]]></content:encoded>
              <pubDate>Thu, 17 Nov 2026 08:30:00 +0100</pubDate>
              <enclosure url="https://radio.test/img.jpg" type="image/jpeg" length="1"/>
            </item>
            <item>
              <title>Sans lien</title>
              <guid>https://radio.test/guid-only</guid>
            </item>
          </channel>
        </rss>
        XML;

    public function testParsesRss(): void
    {
        $items = (new FeedReader(new MockHttpClient()))->parse(self::RSS);

        self::assertCount(2, $items);
        self::assertSame('Bukavu : reprise des cours', $items[0]['title']);
        self::assertSame('https://radio.test/bukavu-cours', $items[0]['link']);
        self::assertStringContainsString('grève des enseignants', $items[0]['summary'], 'content:encoded, plus long, remplace la description');
        self::assertSame('https://radio.test/img.jpg', $items[0]['image']);
        self::assertSame('2026-11-17T07:30:00+00:00', $items[0]['publishedAt']);
        self::assertSame('https://radio.test/guid-only', $items[1]['link']);
    }

    public function testParsesAtom(): void
    {
        $atom = <<<'XML'
            <?xml version="1.0" encoding="UTF-8"?>
            <feed xmlns="http://www.w3.org/2005/Atom">
              <entry>
                <title>Goma : marché rouvert</title>
                <link rel="alternate" href="https://atom.test/goma"/>
                <summary>Le marché Virunga rouvre.</summary>
                <updated>2026-11-16T10:00:00Z</updated>
              </entry>
            </feed>
            XML;

        $items = (new FeedReader(new MockHttpClient()))->parse($atom);

        self::assertCount(1, $items);
        self::assertSame('https://atom.test/goma', $items[0]['link']);
    }

    public function testInvalidXmlGivesNoItem(): void
    {
        self::assertSame([], (new FeedReader(new MockHttpClient()))->parse('<html>pas un flux'));
    }

    public function testLimit(): void
    {
        self::assertCount(1, (new FeedReader(new MockHttpClient()))->parse(self::RSS, 1));
    }

    public function testWrongWeekdayDoesNotShiftTheDate(): void
    {
        // Le 17 novembre 2026 est un mardi : le « Thu » erroné ne doit rien changer.
        self::assertSame('2026-11-17T07:30:00+00:00', FeedReader::normalizeDate('Thu, 17 Nov 2026 08:30:00 +0100'));
        self::assertNull(FeedReader::normalizeDate(''));
        self::assertNull(FeedReader::normalizeDate('n’importe quoi'));
    }

    public function testDiscoverUsesAlternateLinkAndSkipsCommentFeeds(): void
    {
        $html = '<html><head>'
            .'<link rel="alternate" type="application/rss+xml" href="/comments/feed/">'
            .'<link rel="alternate" type="application/rss+xml" href="/feed/">'
            .'</head><body></body></html>';
        $client = new MockHttpClient([new MockResponse($html)]);

        self::assertSame('https://site.test/feed/', (new FeedReader($client))->discover('https://site.test/'));
    }

    public function testDiscoverFallsBackToUsualPaths(): void
    {
        $client = new MockHttpClient(static function (string $method, string $url) {
            return match ($url) {
                'https://site.test/' => new MockResponse('<html><body>Accueil</body></html>'),
                'https://site.test/feed' => new MockResponse(self::RSS),
                default => new MockResponse('', ['http_code' => 404]),
            };
        });

        self::assertSame('https://site.test/feed', (new FeedReader($client))->discover('https://site.test/'));
    }
}
