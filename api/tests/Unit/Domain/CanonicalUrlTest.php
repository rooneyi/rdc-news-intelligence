<?php

declare(strict_types=1);

namespace App\Tests\Unit\Domain;

use App\Domain\Shared\CanonicalUrl;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class CanonicalUrlTest extends TestCase
{
    /** @return iterable<string, array{string, string}> */
    public static function variants(): iterable
    {
        yield 'http to https, www removed' => ['http://www.radiookapi.net/2026/11/17/actualite', 'https://radiookapi.net/2026/11/17/actualite'];
        yield 'tracking parameters removed' => ['https://actualite.cd/x?utm_source=wa&utm_medium=social&fbclid=abc', 'https://actualite.cd/x'];
        yield 'useful parameters kept and sorted, index.php dropped' => ['https://7sur7.cd/index.php?p=12&lang=fr', 'https://7sur7.cd/?lang=fr&p=12'];
        yield 'fragment and trailing slash removed' => ['https://actualite.cd/article/#comments', 'https://actualite.cd/article'];
        yield 'host lower-cased, AMP suffix removed' => ['https://MediaCongo.net/article-123/amp/', 'https://mediacongo.net/article-123'];
        yield 'root keeps its slash' => ['https://radiookapi.net', 'https://radiookapi.net/'];
        yield 'WordPress index.php path prefix removed' => ['https://7sur7.cd/index.php/2026/12/01/titre', 'https://7sur7.cd/2026/12/01/titre'];
    }

    #[DataProvider('variants')]
    public function testNormalize(string $input, string $expected): void
    {
        self::assertSame($expected, CanonicalUrl::normalize($input));
    }

    public function testNotAnUrlIsReturnedUnchanged(): void
    {
        self::assertSame('pas une url', CanonicalUrl::normalize(' pas une url '));
    }
}
