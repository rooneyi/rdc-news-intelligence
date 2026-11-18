<?php

declare(strict_types=1);

namespace App\Tests\Unit\Domain;

use App\Domain\Rdc\ActorCatalog;
use App\Domain\Rdc\RdcCatalog;
use PHPUnit\Framework\TestCase;

final class RdcCatalogTest extends TestCase
{
    public function testTwentySixProvinces(): void
    {
        self::assertCount(26, RdcCatalog::PROVINCES);
    }

    public function testProvinceCodesAreFilteredAndDeduplicated(): void
    {
        self::assertSame(['NK', 'SK'], RdcCatalog::provinces('NK,sk,XX,NK'));
        self::assertSame([], RdcCatalog::provinces(null));
    }

    public function testActorsAreFoundOnWordBoundaries(): void
    {
        $found = ActorCatalog::find('Les FARDC ont repoussé le M23 près de Rutshuru ; la MONUSCO observe.');

        self::assertContains('fardc', $found);
        self::assertContains('m23', $found);
        self::assertContains('monusco', $found);
        self::assertNotContains('adf', ActorCatalog::find('Les cadfs de la maison'));
    }
}
