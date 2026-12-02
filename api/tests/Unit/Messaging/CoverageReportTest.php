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

        self::assertStringContainsString('Aucun des 35 médias suivis', $text);
        self::assertStringContainsString('ne prouve pas qu’elle est fausse', $text);
        self::assertStringNotContainsString('FAUX', $text);
    }

    public function testCoverageWithSourcesAndOldArticleWarning(): void
    {
        $now = new \DateTimeImmutable('2026-12-02T10:00:00+00:00');
        $report = [
            'matches' => [['article' => self::article('2026-03-01T08:00:00+00:00'), 'similarity' => 0.74]],
            'confidence' => ['label' => 'Confirmé par plusieurs médias fiables', 'summary' => '3 médias distincts rapportent ce fait.', 'sources' => [['name' => 'Radio Okapi'], ['name' => 'Actualite.cd'], ['name' => 'OMS']]],
            'searched' => true,
            'sourcesTracked' => 35,
        ];
        $text = CoverageReport::format($report, ['radiookapi' => 'Radio Okapi'], $now);

        self::assertStringContainsString('Confirmé par plusieurs médias fiables', $text);
        self::assertStringContainsString('Radio Okapi, Actualite.cd, OMS', $text);
        self::assertStringContainsString('date du 01/03/2026', $text);
        self::assertStringContainsString('(Radio Okapi, 01/03/2026) https://radiookapi.net/ebola', $text);
        self::assertStringContainsString('pas un verdict', $text);
    }

    public function testRecentArticleHasNoAgeWarning(): void
    {
        $now = new \DateTimeImmutable('2026-12-02T10:00:00+00:00');
        $text = CoverageReport::format(['matches' => [['article' => self::article('2026-12-01T08:00:00+00:00'), 'similarity' => 0.8]], 'confidence' => ['label' => 'Source unique', 'summary' => 'Un seul média.', 'sources' => []], 'searched' => true, 'sourcesTracked' => 35], [], $now);

        self::assertStringNotContainsString('⚠️', $text);
    }

    public function testServiceDown(): void
    {
        self::assertStringContainsString('indisponible', CoverageReport::format(['matches' => [], 'confidence' => null, 'searched' => false, 'sourcesTracked' => 35]));
    }
}
