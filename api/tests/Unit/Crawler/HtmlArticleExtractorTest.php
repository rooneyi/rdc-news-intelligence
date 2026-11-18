<?php

declare(strict_types=1);

namespace App\Tests\Unit\Crawler;

use App\Crawler\HtmlArticleExtractor;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

final class HtmlArticleExtractorTest extends TestCase
{
    public function testExtractsOpenGraphAndBody(): void
    {
        $paragraph = 'Les affrontements entre le M23 et les FARDC ont repris à l’aube près de Rutshuru, selon des sources locales.';
        $html = '<html><head>'
            .'<meta property="og:title" content="Rutshuru : reprise des combats">'
            .'<meta property="og:description" content="Une phrase.">'
            .'<meta property="og:image" content="https://media.test/a.jpg">'
            .'<meta property="article:published_time" content="2026-11-17T06:00:00+01:00">'
            .'</head><body><article>'
            .'<p>'.$paragraph.'</p><p>'.$paragraph.' Des milliers de familles se sont déplacées vers Kiwanja.</p>'
            .'</article></body></html>';
        $extractor = new HtmlArticleExtractor(new MockHttpClient([new MockResponse($html)]));

        $article = $extractor->extractArticle('https://media.test/rutshuru');

        self::assertNotNull($article);
        self::assertSame('Rutshuru : reprise des combats', $article['title']);
        self::assertStringContainsString('Kiwanja', $article['content'], 'le corps prime sur la description Open Graph');
        self::assertSame('https://media.test/a.jpg', $article['image']);
        self::assertSame('2026-11-17T05:00:00+00:00', $article['publishedAt']);
    }

    public function testErrorPageGivesNothing(): void
    {
        $extractor = new HtmlArticleExtractor(new MockHttpClient([new MockResponse('Introuvable', ['http_code' => 404])]));

        self::assertNull($extractor->extractArticle('https://media.test/absent'));
    }

    public function testPageWithoutTitleOrTextGivesNothing(): void
    {
        $extractor = new HtmlArticleExtractor(new MockHttpClient([new MockResponse('<html><body></body></html>')]));

        self::assertNull($extractor->extractArticle('https://media.test/vide'));
    }
}
