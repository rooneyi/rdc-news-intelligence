<?php

declare(strict_types=1);

namespace App\Tests\Unit\Domain;

use App\Domain\Article\Article;
use PHPUnit\Framework\TestCase;

final class ArticleTest extends TestCase
{
    public function testSameArticleThroughTrackedLinkHasSameIdentity(): void
    {
        $a = Article::create('Titre', 'Contenu', 'radiookapi', 'https://www.radiookapi.net/a?utm_source=wa');
        $b = Article::create('Titre', 'Contenu', 'radiookapi', 'http://radiookapi.net/a/');

        self::assertSame('https://radiookapi.net/a', $a->link());
        self::assertSame($a->hash()->value, $b->hash()->value);
    }

    public function testTitleAndContentAreRequired(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        Article::create('  ', 'Contenu', null, null);
    }

    public function testContextAppliesKnownCodesAndTone(): void
    {
        $article = Article::create('Titre', 'Contenu', null, null);
        $article->applyContext([
            'lang' => 'sw',
            'provinces' => ['NK', 'XX'],
            'themes' => ['securite', 'inconnu'],
            'sensitivity' => 'high',
            'tone' => 'negative',
            'tone_score' => -3,
        ]);

        self::assertSame('sw', $article->lang());
        self::assertSame(['NK'], $article->provinces());
        self::assertSame(['securite'], $article->themes());
        self::assertSame('high', $article->sensitivity());
        self::assertSame('negative', $article->tone());
        self::assertSame(-1.0, $article->toneScore());
    }

    public function testUnknownToneIsIgnored(): void
    {
        $article = Article::create('Titre', 'Contenu', null, null);
        $article->applyContext(['tone' => 'furieux']);

        self::assertNull($article->tone());
    }
}
