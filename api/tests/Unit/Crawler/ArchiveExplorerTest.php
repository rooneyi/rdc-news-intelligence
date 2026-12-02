<?php

declare(strict_types=1);

namespace App\Tests\Unit\Crawler;

use App\Crawler\ArchiveExplorer;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

final class ArchiveExplorerTest extends TestCase
{
    public function testPagedFeedUrl(): void
    {
        self::assertSame('https://7sur7.cd/feed?paged=3', ArchiveExplorer::pagedFeedUrl('https://7sur7.cd/feed', 3));
        self::assertSame('https://a.cd/?feed=rss2&paged=2', ArchiveExplorer::pagedFeedUrl('https://a.cd/?feed=rss2', 2));
    }

    public function testFollowsRobotsAndKeepsArticleSitemapsNewestFirst(): void
    {
        $responses = [
            'https://actualite.cd/robots.txt' => "User-agent: *\nSitemap: https://actualite.cd/sitemap_index.xml\n",
            'https://actualite.cd/sitemap_index.xml' => <<<'XML'
                <?xml version="1.0"?>
                <sitemapindex xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">
                  <sitemap><loc>https://actualite.cd/post-sitemap1.xml</loc><lastmod>2024-01-01</lastmod></sitemap>
                  <sitemap><loc>https://actualite.cd/post-sitemap2.xml</loc><lastmod>2026-11-30</lastmod></sitemap>
                  <sitemap><loc>https://actualite.cd/category-sitemap.xml</loc><lastmod>2026-11-30</lastmod></sitemap>
                  <sitemap><loc>https://actualite.cd/author-sitemap.xml</loc></sitemap>
                </sitemapindex>
                XML,
            'https://actualite.cd/post-sitemap2.xml' => <<<'XML'
                <urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">
                  <url><loc>https://actualite.cd/2026/11/29/goma-reprise-des-cours</loc><lastmod>2026-11-29T10:00:00+00:00</lastmod></url>
                  <url><loc>https://actualite.cd/2026/11/30/kinshasa-conseil-des-ministres</loc><lastmod>2026-11-30T08:00:00+00:00</lastmod></url>
                  <url><loc>https://autre-site.com/2026/11/30/hors-domaine</loc></url>
                </urlset>
                XML,
            'https://actualite.cd/post-sitemap1.xml' => <<<'XML'
                <urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">
                  <url><loc><![CDATA[https://actualite.cd/2024/01/01/bonne-annee]]></loc><lastmod>2024-01-01</lastmod></url>
                </urlset>
                XML,
        ];
        $requested = [];
        $client = new MockHttpClient(function (string $method, string $url) use ($responses, &$requested): MockResponse {
            $requested[] = $url;

            return isset($responses[$url]) ? new MockResponse($responses[$url]) : new MockResponse('', ['http_code' => 404]);
        });

        $links = (new ArchiveExplorer($client))->sitemapLinks('https://actualite.cd/', 10);

        self::assertSame([
            'https://actualite.cd/2026/11/30/kinshasa-conseil-des-ministres',
            'https://actualite.cd/2026/11/29/goma-reprise-des-cours',
            'https://actualite.cd/2024/01/01/bonne-annee',
        ], $links);
        self::assertNotContains('https://actualite.cd/category-sitemap.xml', $requested);
        self::assertNotContains('https://actualite.cd/author-sitemap.xml', $requested);
    }

    public function testGuessesSitemapWhenRobotsIsSilent(): void
    {
        $client = new MockHttpClient(function (string $method, string $url): MockResponse {
            return match ($url) {
                'https://radiookapi.net/sitemap.xml' => new MockResponse('<urlset><url><loc>https://radiookapi.net/2026/11/30/actualite/securite/ituri-article</loc></url></urlset>'),
                default => new MockResponse('', ['http_code' => 404]),
            };
        });

        self::assertSame(
            ['https://radiookapi.net/2026/11/30/actualite/securite/ituri-article'],
            (new ArchiveExplorer($client))->sitemapLinks('https://radiookapi.net', 10),
        );
    }

    public function testNoSitemapGivesNothing(): void
    {
        $client = new MockHttpClient(static fn (): MockResponse => new MockResponse('', ['http_code' => 404]));

        self::assertSame([], (new ArchiveExplorer($client))->sitemapLinks('https://exemple.cd', 10));
    }
}
