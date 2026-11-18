<?php

declare(strict_types=1);

namespace App\Tests\Unit\Domain;

use App\Domain\Source\Credibility;
use PHPUnit\Framework\TestCase;

final class CredibilityTest extends TestCase
{
    public function testDefaultsToUnrated(): void
    {
        $c = Credibility::unrated();

        self::assertFalse($c->isRated());
        self::assertFalse($c->isStrong());
        self::assertFalse($c->isWeak());
        self::assertSame('Non évaluée', $c->toArray()['reliabilityLabel']);
    }

    public function testStrongAndWeak(): void
    {
        self::assertTrue((new Credibility('trusted'))->isStrong());
        self::assertTrue((new Credibility('reliable'))->isStrong());
        self::assertTrue((new Credibility('low_trust'))->isWeak());
        self::assertTrue((new Credibility('unreliable'))->isWeak());
        self::assertFalse((new Credibility('average'))->isStrong());
    }

    public function testRejectsUnknownValues(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        new Credibility('reliable', 'gauche');
    }
}
