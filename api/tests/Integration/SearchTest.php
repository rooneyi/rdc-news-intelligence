<?php

declare(strict_types=1);

namespace App\Tests\Integration;

use App\Domain\Veille\VeilleReadModel;

final class SearchTest extends DatabaseTestCase
{
    private VeilleReadModel $read;

    protected function setUp(): void
    {
        parent::setUp();
        $this->read = self::getContainer()->get(VeilleReadModel::class);
        $this->insertArticle(['title' => 'Situation sécuritaire tendue à Beni', 'content' => 'Des attaques attribuées aux ADF.', 'provinces' => ',NK,']);
        $this->insertArticle(['title' => 'Ituri : la riposte Ebola se poursuit à Bunia', 'content' => 'Vaccination des contacts.', 'provinces' => ',IT,']);
        $this->insertArticle(['title' => 'Kinshasa : embouteillages', 'content' => 'La riposte des autorités contre les bouchons.', 'provinces' => ',KN,']);
    }

    public function testSearchIgnoresAccentsAndStems(): void
    {
        $result = $this->read->feed([], [], null, 'securitaires', null, null, 10, 0);

        self::assertSame(1, $result['total']);
        self::assertStringContainsString('Beni', $result['items'][0]->title());
    }

    public function testExactPhraseAndExclusion(): void
    {
        self::assertSame(1, $this->read->feed([], [], null, '"riposte Ebola"', null, null, 10, 0)['total']);
        self::assertSame(1, $this->read->feed([], [], null, 'riposte -Ebola', null, null, 10, 0)['total']);
    }

    public function testTitleMatchesRankFirst(): void
    {
        $result = $this->read->feed([], [], null, 'riposte', null, null, 10, 0, 'pertinence');

        self::assertSame(2, $result['total']);
        self::assertStringContainsString('Ebola', $result['items'][0]->title());
    }

    public function testPartialWordFallsBackToSubstring(): void
    {
        self::assertSame(1, $this->read->feed([], [], null, 'embouteil', null, null, 10, 0)['total']);
    }

    public function testFiltersCombineWithSearch(): void
    {
        self::assertSame(0, $this->read->feed(['KN'], [], null, 'Ebola', null, null, 10, 0)['total']);
    }
}
