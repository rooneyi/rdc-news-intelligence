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

        self::assertStringStartsWith('⛔ NON CONFIRMÉ', $text);
        self::assertStringContainsString('Aucun des 35 médias suivis n’en parle', $text);
        self::assertStringContainsString('Ne partagez pas pour l’instant', $text);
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

        self::assertStringStartsWith('⏳ *INFO ANCIENNE*', $text);
        self::assertStringContainsString('Rapportée le 01/03/2026 par 3 média(s)', $text);
        self::assertStringContainsString('Ne la partagez pas comme une nouvelle', $text);
        self::assertStringContainsString("• Radio Okapi (01/03)", $text);
        self::assertStringContainsString("\nhttps://radiookapi.net/ebola", $text);
        self::assertStringContainsString('pas une décision officielle', $text);
    }

    public function testRecentArticleHasNoAgeWarning(): void
    {
        $now = new \DateTimeImmutable('2026-12-02T10:00:00+00:00');
        $text = CoverageReport::format(['matches' => [['article' => self::article('2026-12-01T08:00:00+00:00'), 'similarity' => 0.8]], 'confidence' => ['label' => 'Source unique', 'summary' => 'Un seul média.', 'sources' => []], 'searched' => true, 'sourcesTracked' => 35], [], $now);

        self::assertStringNotContainsString('⚠️', $text);
        self::assertStringStartsWith('⛔ NON CONFIRMÉ', $text);
        self::assertStringContainsString('Article le plus récent : hier', $text);
    }

    public function testPrecomputedSummaryIsShownInline(): void
    {
        $now = new \DateTimeImmutable('2026-12-02T10:00:00+00:00');
        $text = CoverageReport::format(['matches' => [['article' => self::article('2026-12-02T08:00:00+00:00'), 'similarity' => 0.8]], 'confidence' => ['level' => 'recoupe', 'sources' => [['name' => 'A'], ['name' => 'B']]], 'searched' => true, 'sourcesTracked' => 35, 'storySummary' => 'Les deux médias rapportent la reprise.'], [], $now);

        self::assertStringStartsWith("🟡 PROBABLE, À CONFIRMER\n2 médias en parlent, aucun encore jugé fiable : A · B", $text);
        self::assertStringContainsString("En bref (résumé IA des articles)\nLes deux médias rapportent la reprise.", $text);
        self::assertStringContainsString('aujourd’hui', $text);
    }

    public function testCloseTopicIsNotPresentedAsTheSameFact(): void
    {
        $now = new \DateTimeImmutable('2026-12-02T10:00:00+00:00');
        $text = CoverageReport::format(['matches' => [['article' => self::article('2026-12-01T08:00:00+00:00'), 'similarity' => 0.66]], 'confidence' => ['level' => 'recoupe', 'sources' => [['name' => 'A'], ['name' => 'B']]], 'searched' => true, 'sourcesTracked' => 35, 'weak' => true], [], $now);

        self::assertStringStartsWith('⛔ NON CONFIRMÉ', $text);
        self::assertStringContainsString('aucun ne rapporte exactement ce message', $text);
        self::assertStringNotContainsString('2 médias', $text);
    }

    public function testFactCheckComesFirstAndIsNotCountedAsAMedia(): void
    {
        $fc = Article::create('Non, le Rwanda n’a pas annoncé de confinement suite au prétendu cas d’Ebola à Goma', 'Vérification.', 'congocheck', 'https://congocheck.net/non-rwanda-confinement', publishedAt: '2026-05-17T15:03:37+00:00');
        $text = CoverageReport::format(['matches' => [], 'confidence' => null, 'searched' => true, 'sourcesTracked' => 37, 'factchecks' => [['article' => $fc, 'similarity' => 0.8]]], ['congocheck' => 'Congo Check'], new \DateTimeImmutable('2026-12-02'), 'fr', true);

        self::assertStringStartsWith("❌ *FAUX*\nCongo Check a vérifié : c’est faux.\n👉 *Ne partagez pas.*", $text);
        self::assertStringContainsString('🧾 *Déjà vérifié par Congo Check* (17/05/2026)', $text);
        self::assertStringContainsString("https://congocheck.net/non-rwanda-confinement\n", $text);
    }

    public function testReliableRecentCoverageIsProbablyTrue(): void
    {
        $now = new \DateTimeImmutable('2026-12-02T10:00:00+00:00');
        $text = CoverageReport::format(['matches' => [['article' => self::article('2026-12-01T08:00:00+00:00'), 'similarity' => 0.82]], 'confidence' => ['level' => 'confirme', 'sources' => [['name' => 'Radio Okapi'], ['name' => 'Actualite.cd'], ['name' => 'OMS']]], 'searched' => true, 'sourcesTracked' => 35], [], $now);

        self::assertStringStartsWith("✅ PROBABLEMENT VRAI\n3 médias en parlent, dont des médias fiables : Radio Okapi · Actualite.cd · OMS\n👉 Vous pouvez partager, en citant la source.", $text);
    }

    public function testDenialInTheArticlesBeatsTheMediaCount(): void
    {
        $now = new \DateTimeImmutable('2026-12-02T10:00:00+00:00');
        $denial = Article::create('Le ministère de la Santé dément tout cas d’Ebola à Kinshasa', 'Le ministère parle d’une fausse alerte.', 'radiookapi', 'https://www.radiookapi.net/dementi', publishedAt: '2026-12-01T08:00:00+00:00');
        $text = CoverageReport::format(['matches' => [['article' => $denial, 'similarity' => 0.8]], 'confidence' => ['level' => 'confirme', 'sources' => [['name' => 'Radio Okapi'], ['name' => 'OMS']]], 'searched' => true, 'sourcesTracked' => 35], ['radiookapi' => 'Radio Okapi'], $now);

        self::assertStringStartsWith("❌ DÉMENTI\nLes médias rapportent un démenti (Radio Okapi).\n👉 Ne partagez pas comme un fait.", $text);
    }

    public function testSingleOutletIsNotConfirmed(): void
    {
        $now = new \DateTimeImmutable('2026-12-02T10:00:00+00:00');
        $text = CoverageReport::format(['matches' => [['article' => self::article('2026-12-01T08:00:00+00:00'), 'similarity' => 0.8]], 'confidence' => ['level' => 'source_unique', 'sources' => [['name' => 'Radio Okapi']]], 'searched' => true, 'sourcesTracked' => 35], [], $now);

        self::assertStringStartsWith("⛔ NON CONFIRMÉ\nUn seul média en parle : Radio Okapi.\n👉 Ne partagez pas pour l’instant.", $text);
    }

    public function testSingleReliableOutletIsLikelyButToBeConfirmed(): void
    {
        $now = new \DateTimeImmutable('2026-12-02T10:00:00+00:00');
        $text = CoverageReport::format(['matches' => [['article' => self::article('2026-12-01T08:00:00+00:00'), 'similarity' => 0.8]], 'confidence' => ['level' => 'source_unique', 'strong' => 1, 'sources' => [['name' => 'Radio Okapi']]], 'searched' => true, 'sourcesTracked' => 35], [], $now);

        self::assertStringStartsWith("🟡 PROBABLE, À CONFIRMER\nUn seul média en parle, jugé fiable : Radio Okapi.\n👉 Attendez une deuxième source fiable avant de partager.", $text);
    }

    public function testFactCheckWithUnclearTitleAsksToReadIt(): void
    {
        $fc = Article::create('Ce que l’on sait de la vidéo du pont de Matadi', 'Vérification.', 'congocheck', 'https://congocheck.net/matadi', publishedAt: '2026-11-17T15:03:37+00:00');
        $text = CoverageReport::format(['matches' => [], 'confidence' => null, 'searched' => true, 'sourcesTracked' => 37, 'factchecks' => [['article' => $fc, 'similarity' => 0.8]]], ['congocheck' => 'Congo Check'], new \DateTimeImmutable('2026-12-02'));

        self::assertStringStartsWith("🧾 DÉJÀ VÉRIFIÉ\nCongo Check a déjà vérifié cette information.\n👉 Lisez la vérification avant de partager.", $text);
    }

    public function testEnglishVerdict(): void
    {
        $text = CoverageReport::format(['matches' => [], 'confidence' => null, 'searched' => true, 'sourcesTracked' => 35], [], null, 'en');

        self::assertStringStartsWith("⛔ NOT CONFIRMED\nNone of the 35 media we follow reports it.\n👉 Do not share it for now.", $text);
    }

    public function testServiceDown(): void
    {
        self::assertStringContainsString('indisponible', CoverageReport::format(['matches' => [], 'confidence' => null, 'searched' => false, 'sourcesTracked' => 35]));
    }
}
