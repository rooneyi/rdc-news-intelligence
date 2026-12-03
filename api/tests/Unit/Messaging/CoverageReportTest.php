<?php

declare(strict_types=1);

namespace App\Tests\Unit\Messaging;

use App\Application\Messaging\CoverageReport;
use App\Domain\Article\Article;
use PHPUnit\Framework\TestCase;

final class CoverageReportTest extends TestCase
{
    private static function article(string $published): Article
    {
        return Article::create('Ebola à Beni : nouveaux cas confirmés', str_repeat('Texte. ', 20), 'radiookapi', 'https://www.radiookapi.net/ebola', publishedAt: $published);
    }

    public function testNothingFoundIsPrudentNotAVerdict(): void
    {
        $text = CoverageReport::format(['matches' => [], 'confidence' => null, 'searched' => true, 'sourcesTracked' => 35]);

        self::assertStringContainsString('Aucun média suivi n’en parle', $text);
        self::assertStringContainsString('35 médias vérifiés', $text);
        self::assertStringContainsString('ne prouve pas que c’est faux', $text);
        self::assertStringNotContainsString('FAUX', $text);
    }

    public function testCoverageWithSourcesAndOldArticleWarning(): void
    {
        $now = new \DateTimeImmutable('2026-12-02T10:00:00+00:00');
        $report = [
            'matches' => [['article' => self::article('2026-03-01T08:00:00+00:00'), 'similarity' => 0.74]],
            'confidence' => ['level' => 'confirme', 'label' => 'Confirmé par plusieurs médias fiables', 'summary' => '3 médias distincts rapportent ce fait.', 'sources' => [['name' => 'Radio Okapi'], ['name' => 'Actualite.cd'], ['name' => 'OMS']]],
            'searched' => true,
            'sourcesTracked' => 35,
        ];
        $text = CoverageReport::format($report, ['radiookapi' => 'Radio Okapi'], $now, 'fr', true, 'https://site.test');

        self::assertStringStartsWith('🟢 *Confirmé par plusieurs médias fiables*', $text);
        self::assertStringContainsString('3 médias : Radio Okapi · Actualite.cd · OMS', $text);
        self::assertStringContainsString('date du 01/03/2026', $text);
        self::assertStringContainsString("• Radio Okapi (01/03)", $text);
        self::assertStringContainsString("\nhttps://radiookapi.net/ebola", $text);
        self::assertStringContainsString('pas si c’est vrai', $text);
    }

    public function testRecentArticleHasNoAgeWarning(): void
    {
        $now = new \DateTimeImmutable('2026-12-02T10:00:00+00:00');
        $text = CoverageReport::format(['matches' => [['article' => self::article('2026-12-01T08:00:00+00:00'), 'similarity' => 0.8]], 'confidence' => ['label' => 'Source unique', 'summary' => 'Un seul média.', 'sources' => []], 'searched' => true, 'sourcesTracked' => 35], [], $now);

        self::assertStringNotContainsString('⚠️', $text);
        self::assertStringContainsString('Article le plus récent : hier', $text);
    }

    public function testPrecomputedSummaryIsShownInline(): void
    {
        $now = new \DateTimeImmutable('2026-12-02T10:00:00+00:00');
        $text = CoverageReport::format(['matches' => [['article' => self::article('2026-12-02T08:00:00+00:00'), 'similarity' => 0.8]], 'confidence' => ['level' => 'recoupe', 'sources' => [['name' => 'A'], ['name' => 'B']]], 'searched' => true, 'sourcesTracked' => 35, 'storySummary' => 'Les deux médias rapportent la reprise.'], [], $now);

        self::assertStringStartsWith('🔵 Rapporté par plusieurs médias', $text);
        self::assertStringContainsString("En bref (résumé IA des articles)\nLes deux médias rapportent la reprise.", $text);
        self::assertStringContainsString('aujourd’hui', $text);
    }

    public function testCloseTopicIsNotPresentedAsTheSameFact(): void
    {
        $now = new \DateTimeImmutable('2026-12-02T10:00:00+00:00');
        $text = CoverageReport::format(['matches' => [['article' => self::article('2026-12-01T08:00:00+00:00'), 'similarity' => 0.66]], 'confidence' => ['level' => 'recoupe', 'sources' => [['name' => 'A'], ['name' => 'B']]], 'searched' => true, 'sourcesTracked' => 35, 'weak' => true], [], $now);

        self::assertStringStartsWith('🟠 Sujet proche, fait exact non confirmé', $text);
        self::assertStringContainsString('aucun ne rapporte exactement ce message', $text);
        self::assertStringNotContainsString('2 médias', $text);
    }

    public function testFactCheckComesFirstAndIsNotCountedAsAMedia(): void
    {
        $fc = Article::create('Non, le Rwanda n’a pas annoncé de confinement suite au prétendu cas d’Ebola à Goma', 'Vérification.', 'congocheck', 'https://congocheck.net/non-rwanda-confinement', publishedAt: '2026-05-17T15:03:37+00:00');
        $text = CoverageReport::format(['matches' => [], 'confidence' => null, 'searched' => true, 'sourcesTracked' => 37, 'factchecks' => [['article' => $fc, 'similarity' => 0.8]]], ['congocheck' => 'Congo Check'], new \DateTimeImmutable('2026-12-02'), 'fr', true);

        self::assertStringStartsWith('🧾 *Déjà vérifié par Congo Check* (17/05/2026)', $text);
        self::assertStringContainsString("https://congocheck.net/non-rwanda-confinement\n", $text);
        self::assertStringContainsString('Aucun autre média suivi n’en parle', $text);
        self::assertStringContainsString('Lisez la vérification ci-dessus', $text);
    }

    public function testServiceDown(): void
    {
        self::assertStringContainsString('indisponible', CoverageReport::format(['matches' => [], 'confidence' => null, 'searched' => false, 'sourcesTracked' => 35]));
    }
}
