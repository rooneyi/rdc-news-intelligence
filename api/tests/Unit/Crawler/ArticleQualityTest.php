<?php

declare(strict_types=1);

namespace App\Tests\Unit\Crawler;

use App\Crawler\ArticleQuality;
use App\Crawler\FeedReader;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class ArticleQualityTest extends TestCase
{
    private const TEXT = 'Les affrontements entre le M23 et les FARDC ont repris à l’aube près de Rutshuru, selon des sources locales concordantes.';

    public function testAcceptsARealArticle(): void
    {
        self::assertNull(ArticleQuality::reject('Rutshuru : reprise des combats entre M23 et FARDC', self::TEXT, 'https://radiookapi.net/2026/11/30/actualite/securite/rutshuru-reprise'));
    }

    /** @return iterable<string, array{string, string, ?string, string}> */
    public static function rejected(): iterable
    {
        yield 'DW section page' => ['IDHAA YA KISWAHILI', self::TEXT, 'https://dw.com/sw/idhaa-ya-kiswahili/s-11588', 'titre_de_rubrique'];
        yield 'category listing' => ['Toute l’actualité sécuritaire du Nord-Kivu', self::TEXT, 'https://actualite.cd/categorie/securite', 'page_de_liste'];
        yield 'pagination' => ['Archives de la rédaction, page suivante', self::TEXT, 'https://7sur7.cd/page/3', 'page_de_liste'];
        yield 'classified ad' => ['Petites annonces | mediacongo.net', self::TEXT, 'https://mediacongo.net/annonce-mediacongo-53310.html', 'page_de_liste'];
        yield 'news listing page' => ['Actualités | mediacongo.net', self::TEXT, 'https://mediacongo.net/articles-actualite-1.html', 'page_de_liste'];
        yield 'radio programme page' => ['Journal français midi', self::TEXT, 'https://radiookapi.net/emissions-2/journal-francais/2012/07/06/journal-francais-midi-2138', 'page_de_liste'];
        yield 'cloudflare bot trap' => ['Delving into the Intricacies of Meiosis: A Scientific Exploration', self::TEXT, 'https://acp.cd/cdn-cgi/content?id=abc', 'page_anti_robot'];
        yield 'home page' => ['Radio Okapi, la radio de la paix', self::TEXT, 'https://radiookapi.net/', 'page_d_accueil'];
        yield 'empty text' => ['Kinshasa : conseil des ministres', 'Lire la suite', 'https://a.cd/x', 'texte_trop_court'];
        yield 'short title' => ['Vidéo', self::TEXT, 'https://a.cd/x', 'titre_trop_court'];
    }

    #[DataProvider('rejected')]
    public function testRejects(string $title, string $content, ?string $link, string $reason): void
    {
        self::assertSame($reason, ArticleQuality::reject($title, $content, $link));
    }

    public function testDurationsAndImplausibleDatesAreNotDates(): void
    {
        self::assertNull(FeedReader::normalizeDate('PT2M33S'));
        self::assertNull(FeedReader::normalizeDate('1970-01-01T00:00:00Z'));
        self::assertNull(FeedReader::normalizeDate('2099-01-01T00:00:00Z'));
        self::assertSame('2026-11-17T07:30:00+00:00', FeedReader::normalizeDate('2026-11-17T08:30:00+01:00'));
    }

    public function testGeneralistSourcesKeepOnlyRdcNews(): void
    {
        self::assertSame('hors_rdc', ArticleQuality::rejectForSource('international', 'Australia swelters through hot night as heatwave persists', 'Temperatures stayed above 30C in Sydney.'));
        self::assertSame('hors_rdc', ArticleQuality::rejectForSource('international', 'После атаки у посольства ФРГ', 'Германия ускорила поставку.'));
        self::assertNull(ArticleQuality::rejectForSource('international', 'Ebola outbreak spreads in eastern DR Congo', 'Cases rose in Ituri.'));
        self::assertNull(ArticleQuality::rejectForSource('international', 'Wakimbizi wa Goma warejea makwao', 'Hali ya usalama imeimarika.'));
        self::assertNull(ArticleQuality::rejectForSource('international', 'Sénégal : deuil à Bargny', 'Le président Tshisekedi a présenté ses condoléances.'));
        self::assertNull(ArticleQuality::rejectForSource('media', 'Football : victoire à Dakar', 'Match amical.'), 'les médias congolais ne sont pas filtrés');
        self::assertFalse(ArticleQuality::aboutRdc('Benin elections', 'Cotonou votes.'));
    }

}
