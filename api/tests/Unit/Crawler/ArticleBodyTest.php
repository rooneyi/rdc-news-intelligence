<?php

declare(strict_types=1);

namespace App\Tests\Unit\Crawler;

use App\Crawler\ArticleBody;
use PHPUnit\Framework\TestCase;

final class ArticleBodyTest extends TestCase
{
    private const P1 = 'Le mouvement citoyen LUCHA annonce des actions de désobéissance civique contre la promulgation de la loi référendaire.';
    private const P2 = 'Dans une déclaration rendue publique à Goma, la LUCHA dénonce une recherche de présidence à vie et appelle à la mobilisation.';

    public function testSidebarHeadlinesAreNotTheArticle(): void
    {
        $html = '<html><body><div class="article_ttext"><p>'.self::P1.'</p><p>'.self::P2.'</p></div>'
            .'<div class="article_mright"><p><b><a href="/p">Politique</a></b> <a href="/a1">Crise pouvoir-CENCO : Shabani joue l’apaisement, Kabuya rallume le feu</a></p>'
            .'<p><b><a href="/p">Politique</a></b> <a href="/a2">François Muamba accuse Kabila de trahison et enterre l’accord de Nairobi</a></p></div></body></html>';

        $body = (string) ArticleBody::extract($html, 'Promulgation de la loi référendaire : la LUCHA annonce des actions de désobéissance');

        self::assertStringContainsString('désobéissance civique', $body);
        self::assertStringNotContainsString('Shabani', $body);
        self::assertStringNotContainsString('Muamba', $body);
    }

    public function testBoilerplateAndKeywordLinesDropped(): void
    {
        $html = '<html><body><header><p>Abonnez-vous à la newsletter pour recevoir les informations en temps réel chaque jour</p></header>'
            .'<div class="entry-content"><p>'.self::P1.'</p><p>'.self::P2.'</p><p>RDC, NEWS, ACTUALITÉ, SANTÉ, EBOLA, ITURI, CENTRE, TRAITEMENT</p>'
            .'<p>© 2026 Copyright RFI - Tous droits réservés. RFI n\'est pas responsable des contenus externes.</p></div>'
            .'<div class="related-posts"><p>À lire aussi : un tout autre sujet très long qui ne concerne pas cet article du tout</p></div></body></html>';

        $body = (string) ArticleBody::extract($html, 'La LUCHA annonce des actions de désobéissance civique');

        self::assertSame(self::P1."\n".self::P2, $body);
    }

    public function testStructuredDataBodyPreferred(): void
    {
        $text = str_repeat('Le gouverneur du Nord-Kivu a présidé une réunion de sécurité à Goma ce mardi. ', 4);
        $html = '<html><head><script type="application/ld+json">{"@context":"https://schema.org","@graph":[{"@type":"NewsArticle","articleBody":'.json_encode($text).'}]}</script></head>'
            .'<body><p>Bloc sans rapport mais assez long pour être pris par erreur si on ne regardait que les paragraphes.</p></body></html>';

        self::assertSame(trim($text), ArticleBody::extract($html, 'Goma : réunion de sécurité'));
    }

    public function testSplitArticleBlocksAreJoined(): void
    {
        $html = '<html><body><div class="article-content-description"><p>'.self::P1.'</p></div><figure><p>Légende photo</p></figure>'
            .'<div class="article-content-description article-content"><p>'.self::P2.'</p><p>'.self::P2.' Suite.</p></div></body></html>';

        $body = (string) ArticleBody::extract($html, 'La LUCHA annonce des actions de désobéissance civique');

        self::assertStringStartsWith(self::P1, $body);
    }

    public function testCleanTitle(): void
    {
        self::assertSame('Promulgation de la loi référendaire : la LUCHA annonce', ArticleBody::cleanTitle('Actualité | Promulgation de la loi référendaire : la LUCHA annonce | mediacongo.net', 'https://mediacongo.net/x'));
        self::assertSame('Ebola : huit jours sans nouveau cas positif', ArticleBody::cleanTitle('Ebola : huit jours sans nouveau cas positif — Ouragan.cd', 'https://ouragan.cd/x'));
        self::assertSame('Goma - Kinshasa : le vol reprend', ArticleBody::cleanTitle('Goma - Kinshasa : le vol reprend', 'https://7sur7.cd/x'));
    }

    public function testCleanTextAndTitleOverlap(): void
    {
        self::assertSame(self::P1, ArticleBody::cleanText("Pour afficher ce contenu YouTube, il est nécessaire d'autoriser les cookies.\n".self::P1));
        self::assertTrue(ArticleBody::startsWithBoilerplate('© 2026 Copyright RFI - Tous droits réservés.'));
        self::assertGreaterThan(0.5, ArticleBody::titleOverlap('La LUCHA annonce des actions de désobéissance civique', self::P1));
        self::assertLessThan(0.2, ArticleBody::titleOverlap('Ebola : huit jours sans nouveau cas à Mongbwalu', self::P1));
    }
}
