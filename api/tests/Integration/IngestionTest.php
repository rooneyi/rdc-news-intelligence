<?php

declare(strict_types=1);

namespace App\Tests\Integration;

use App\Domain\Article\Article;
use App\Domain\Article\ArticleRepository;

final class IngestionTest extends DatabaseTestCase
{
    public function testSameArticleIsStoredOnce(): void
    {
        $repo = self::getContainer()->get(ArticleRepository::class);

        $first = $repo->saveIfNew(Article::create('Mpox à Kamituga', 'Nouveaux cas.', 'radio_maendeleo', 'https://radiomaendeleo.info/mpox?utm_source=wa'));
        $again = $repo->saveIfNew(Article::create('Mpox à Kamituga', 'Nouveaux cas.', 'radio_maendeleo', 'http://www.radiomaendeleo.info/mpox/'));

        self::assertNotNull($first);
        self::assertNull($again, 'Le même lien sous une autre forme ne doit pas créer de doublon.');
        self::assertSame(1, (int) $this->db->fetchOne('SELECT COUNT(*) FROM articles'));
    }

    public function testDifferentOutletsReportingTheSameFactAreKept(): void
    {
        $repo = self::getContainer()->get(ArticleRepository::class);

        $repo->saveIfNew(Article::create('Mpox à Kamituga', 'Nouveaux cas.', 'a', 'https://a.cd/mpox'));
        $repo->saveIfNew(Article::create('Mpox à Kamituga', 'Nouveaux cas.', 'b', 'https://b.cd/mpox'));

        self::assertSame(2, (int) $this->db->fetchOne('SELECT COUNT(*) FROM articles'));
    }
}
