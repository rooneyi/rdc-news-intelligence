<?php

declare(strict_types=1);

namespace App\Tests\Unit\Application;

use App\Application\Trust\ConfidenceIndex;
use App\Domain\Source\Credibility;
use App\Domain\Source\Source;
use PHPUnit\Framework\TestCase;

final class ConfidenceIndexTest extends TestCase
{
    private ConfidenceIndex $index;

    /** @var array<string, Source> */
    private array $sources;

    protected function setUp(): void
    {
        $this->index = new ConfidenceIndex();
        $this->sources = [
            'okapi' => new Source('okapi', 'Radio Okapi', 'auto', 'https://radiookapi.net'),
            'a' => new Source('a', 'Média A', 'auto', 'https://a.cd'),
            'b' => new Source('b', 'Média B', 'auto', 'https://b.cd'),
            'ocha' => new Source('ocha', 'OCHA', 'rss', 'https://reliefweb.int', kind: 'onu'),
        ];
    }

    public function testSingleUnratedSource(): void
    {
        $r = $this->index->assess(['a'], [], $this->sources);

        self::assertSame('source_unique', $r['level']);
        self::assertSame(1, $r['count']);
    }

    public function testSingleWeakSourceMustBeVerified(): void
    {
        $r = $this->index->assess(['a'], ['a' => new Credibility('unreliable')], $this->sources);

        self::assertSame('a_verifier', $r['level']);
    }

    public function testTwoUnratedSourcesAreCorroborated(): void
    {
        self::assertSame('recoupe', $this->index->assess(['a', 'b', 'a'], [], $this->sources)['level']);
    }

    public function testThreeSourcesWithOneReliableAreConfirmed(): void
    {
        $r = $this->index->assess(['a', 'b', 'okapi'], ['okapi' => new Credibility('trusted')], $this->sources);

        self::assertSame('confirme', $r['level']);
        self::assertSame(1, $r['strong']);
    }

    public function testInstitutionalSourcesCountAsStrong(): void
    {
        $r = $this->index->assess(['ocha', 'okapi'], ['okapi' => new Credibility('reliable')], $this->sources);

        self::assertSame('confirme', $r['level']);
        self::assertTrue($r['sources'][0]['authority']);
    }
}
