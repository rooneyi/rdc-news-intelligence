<?php

declare(strict_types=1);

namespace App\Tests\Integration;

final class ApiTest extends DatabaseTestCase
{
    private const ADMIN = 'admin-test-token-0123456789';

    public function testPublicEndpoints(): void
    {
        $this->insertArticle(['title' => 'Rutshuru : affrontements', 'provinces' => ',NK,', 'themes' => ',securite,', 'tone' => 'negative']);

        foreach (['/api/v1/articles', '/api/v1/articles/facets', '/api/v1/sources', '/api/v1/signals', '/api/v1/actors', '/api/v1/blind-spots', '/api/v1/stats'] as $uri) {
            self::assertSame(200, $this->request('GET', $uri)->getStatusCode(), $uri);
        }
        $list = json_decode((string) $this->request('GET', '/api/v1/articles?tone=negative')->getContent(), true);
        self::assertSame(1, $list['total']);
        self::assertSame('unrated', $list['items'][0]['sourceReliability']);
    }

    public function testArticlePageCarriesConfidence(): void
    {
        $id = $this->insertArticle(['title' => 'Rutshuru : affrontements entre M23 et FARDC', 'provinces' => ',NK,']);
        $this->insertArticle(['title' => 'Affrontements M23 FARDC à Rutshuru', 'provinces' => ',NK,', 'source_id' => 'radiookapi']);

        $data = json_decode((string) $this->request('GET', '/api/v1/articles/'.$id)->getContent(), true);

        self::assertSame('recoupe', $data['confidence']['level']);
        self::assertSame(2, $data['confidence']['count']);
    }

    public function testAdminRoutesRequireToken(): void
    {
        self::assertSame(401, $this->request('GET', '/api/v1/admin/rumours')->getStatusCode());
        self::assertSame(401, $this->request('PUT', '/api/v1/admin/sources/radiookapi/credibility', [], '{}')->getStatusCode());
    }

    public function testAdminRatesASource(): void
    {
        $auth = ['Authorization' => 'Bearer '.self::ADMIN];

        $ok = $this->request('PUT', '/api/v1/admin/sources/radiookapi/credibility', $auth, '{"reliability":"trusted","bias":"neutral","transparency":"high"}');
        $bad = $this->request('PUT', '/api/v1/admin/sources/radiookapi/credibility', $auth, '{"reliability":"excellent"}');
        $unknown = $this->request('PUT', '/api/v1/admin/sources/inconnue/credibility', $auth, '{}');

        self::assertSame(200, $ok->getStatusCode());
        self::assertSame(422, $bad->getStatusCode());
        self::assertSame(404, $unknown->getStatusCode());
        self::assertSame('trusted', $this->db->fetchOne("SELECT reliability FROM source_ratings WHERE source_id = 'radiookapi'"));
    }

    public function testAdminActivityFillsEveryDay(): void
    {
        $this->insertArticle(['title' => 'Goma : reprise des cours']);

        $response = $this->request('GET', '/api/v1/admin/activity?days=14', ['Authorization' => 'Bearer '.self::ADMIN]);
        $data = json_decode((string) $response->getContent(), true);

        self::assertSame(200, $response->getStatusCode());
        self::assertCount(14, $data['publications']);
        self::assertSame(1, $data['totals']['articlesPeriod']);
    }

    public function testRssFeedIsValidXml(): void
    {
        $this->insertArticle(['title' => 'Bukavu : marché rouvert', 'provinces' => ',SK,', 'link' => 'https://a.cd/x']);

        $response = $this->request('GET', '/api/v1/rss?province=SK');

        self::assertSame(200, $response->getStatusCode());
        self::assertNotFalse(simplexml_load_string((string) $response->getContent()));
    }
}
