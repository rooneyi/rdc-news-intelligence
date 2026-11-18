<?php

declare(strict_types=1);

namespace App\Tests\Unit\Application;

use App\Application\Intelligence\IntelligenceService;
use App\Application\Veille\StoryMatcher;
use App\Domain\Article\Article;
use App\Domain\Article\ArticleHash;
use App\Tests\Unit\InMemoryReadModel;
use PHPUnit\Framework\TestCase;

final class StoryMatcherTest extends TestCase
{
    public function testGroupsTheSameEventAcrossOutlets(): void
    {
        $main = self::article(1, 'Rutshuru : nouveaux affrontements entre le M23 et les FARDC', 'okapi', ['NK']);
        $read = new InMemoryReadModel([
            self::article(2, 'Affrontements M23-FARDC à Rutshuru : des milliers de déplacés', 'actualite', ['NK']),
            self::article(3, 'Nord-Kivu : nouveaux affrontements M23 FARDC à Rutshuru', '7sur7', ['NK']),
            self::article(4, 'Kinshasa : la CENI publie le calendrier électoral', 'actualite', ['KN']),
        ]);

        $result = (new StoryMatcher($read))->around($main);

        self::assertSame(['okapi', 'actualite', '7sur7'], $result['sources']);
        self::assertNotContains(4, array_map(static fn ($s) => $s['article']->id(), $result['story']));
    }

    public function testRumourMaskHidesPhoneNumbersAndEmails(): void
    {
        $masked = IntelligenceService::mask('Appelez le +243 812 345 678 ou ecrivez a jean.k@example.com');

        self::assertStringNotContainsString('812', $masked);
        self::assertStringNotContainsString('example.com', $masked);
    }

    /** @param list<string> $provinces */
    private static function article(int $id, string $title, string $source, array $provinces): Article
    {
        return new Article(
            $id,
            $title,
            $title,
            $source,
            'https://example.cd/'.$id,
            new ArticleHash((string) $id),
            [],
            null,
            '2026-11-15T10:00:00+00:00',
            new \DateTimeImmutable('2026-11-15T10:00:00+00:00'),
            'fr',
            $provinces,
            ['securite'],
        );
    }
}
