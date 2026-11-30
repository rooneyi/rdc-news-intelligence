<?php

declare(strict_types=1);

namespace App\Tests\Unit\Application;

use App\Application\Evaluation\Metrics;
use PHPUnit\Framework\TestCase;

final class MetricsTest extends TestCase
{
    public function testSingleLabel(): void
    {
        $m = Metrics::singleLabel([['fr', 'fr'], ['fr', 'fr'], ['sw', 'fr'], ['sw', 'sw']]);

        self::assertSame(0.75, $m['accuracy']);
        self::assertSame(1.0, $m['perClass']['sw']['precision']);
        self::assertSame(0.5, $m['perClass']['sw']['recall']);
        self::assertSame(1, $m['confusion']['sw']['fr']);
    }

    public function testMultiLabelMicroAverage(): void
    {
        // 3 vraies provinces trouvées, 1 en trop, 1 manquée.
        $m = Metrics::multiLabel([[['NK', 'SK'], ['NK', 'SK']], [['IT'], ['IT', 'KN']], [['MN'], []]]);

        self::assertSame(0.75, $m['precision']);
        self::assertSame(0.75, $m['recall']);
        self::assertSame(0.3333, $m['exactMatch']);
    }

    public function testBinary(): void
    {
        $m = Metrics::binary([[true, true], [true, false], [false, true], [false, false]]);

        self::assertSame(0.5, $m['precision']);
        self::assertSame(0.5, $m['recall']);
        self::assertSame(0.5, $m['accuracy']);
    }

    public function testEmptyInputs(): void
    {
        self::assertSame(0.0, Metrics::singleLabel([])['accuracy']);
        self::assertSame(0.0, Metrics::multiLabel([])['f1']);
    }
}
