<?php

declare(strict_types=1);

namespace App\Tests\Integration;

use App\Application\Veille\StoryMatcher;
use App\Domain\Article\ArticleRepository;
use App\Domain\Article\EmbeddingStore;
use App\Domain\Veille\VeilleReadModel;

/** pgvector : stockage des vecteurs, recherche hybride, regroupement par le sens. */
final class EmbeddingTest extends DatabaseTestCase
{
    private EmbeddingStore $store;

    protected function setUp(): void
    {
        parent::setUp();
        $this->store = self::getContainer()->get(EmbeddingStore::class);
    }

    /** Vecteur unitaire de 384 dimensions orienté surtout vers l'axe donné. */
    private static function vec(int $axis, int $noiseAxis = 383, float $noise = 0.0): array
    {
        $v = array_fill(0, 384, 0.0);
        $v[$axis] = 1.0;
        $v[$noiseAxis] += $noise;

        return $v;
    }

    public function testStoreFindsMissingAndNearest(): void
    {
        $a = $this->insertArticle(['title' => 'Uvira : choléra']);
        $b = $this->insertArticle(['title' => 'Kinshasa : embouteillages']);
        $c = $this->insertArticle(['title' => 'Sans vecteur']);
        $this->store->save($a, self::vec(0), 'test');
        $this->store->save($b, self::vec(1), 'test');
        $this->store->save($b, self::vec(1), 'test'); // ré-enregistrement idempotent

        self::assertSame(2, $this->store->count());
        self::assertSame([$c], $this->store->missing(10));
        self::assertSame([$a], array_keys($this->store->nearest(self::vec(0, 1, 0.2), ['TRUE'], [], 0.5)));
    }

    public function testHybridSearchFindsArticlesByMeaning(): void
    {
        $cholera = $this->insertArticle(['title' => 'Habari za Uvira: kipindupindu', 'content' => 'Wagonjwa wapya.']);
        $traffic = $this->insertArticle(['title' => 'Kinshasa : embouteillages', 'content' => 'Circulation difficile.']);
        $this->store->save($cholera, self::vec(0), 'test');
        $this->store->save($traffic, self::vec(1), 'test');
        $read = self::getContainer()->get(VeilleReadModel::class);

        // « épidémie » ne figure dans aucun texte : seul le sens (vecteur proche de l'axe 0) le relie au choléra.
        $result = $read->feed([], [], null, 'épidémie', null, null, 10, 0, 'pertinence', null, self::vec(0, 2, 0.3));

        self::assertSame(1, $result['total']);
        self::assertSame('hybride', $result['mode']);
        self::assertSame($cholera, $result['items'][0]->id());
    }

    public function testHybridSearchKeepsKeywordMatchesAndFilters(): void
    {
        $nk = $this->insertArticle(['title' => 'Rutshuru : affrontements', 'provinces' => ',NK,']);
        $kn = $this->insertArticle(['title' => 'Kinshasa : affrontements entre supporters', 'provinces' => ',KN,']);
        $this->store->save($nk, self::vec(5), 'test');
        $this->store->save($kn, self::vec(6), 'test');
        $read = self::getContainer()->get(VeilleReadModel::class);

        $all = $read->feed([], [], null, 'affrontements', null, null, 10, 0, 'pertinence', null, self::vec(5));
        $north = $read->feed(['NK'], [], null, 'affrontements', null, null, 10, 0, 'pertinence', null, self::vec(5));

        self::assertSame(2, $all['total']);
        self::assertSame($nk, $all['items'][0]->id(), 'trouvé par les deux méthodes, il passe devant');
        self::assertSame(1, $north['total']);
    }

    public function testSameFactInAnotherLanguageJoinsTheStory(): void
    {
        $fr = $this->insertArticle(['title' => 'Rutshuru : le M23 reprend Kiwanja', 'provinces' => ',NK,', 'source_id' => 'radiookapi']);
        $sw = $this->insertArticle(['title' => 'Waasi wa M23 wauteka mji wa Kiwanja', 'provinces' => ',NK,', 'source_id' => 'bbc_swahili']);
        $other = $this->insertArticle(['title' => 'Rutshuru : rentrée scolaire', 'provinces' => ',NK,', 'source_id' => 'actualite_cd']);
        $this->store->save($fr, self::vec(10, 11, 0.2), 'test');
        $this->store->save($sw, self::vec(10, 12, 0.2), 'test');
        $this->store->save($other, self::vec(20), 'test');
        $article = self::getContainer()->get(ArticleRepository::class)->find($fr);

        $around = self::getContainer()->get(StoryMatcher::class)->around($article);
        $ids = array_map(static fn ($s) => $s['article']->id(), $around['story']);

        self::assertContains($sw, $ids, 'aucun mot du titre en commun, mais le même sens');
        self::assertNotContains($other, $ids);
        self::assertSame(['radiookapi', 'bbc_swahili'], $around['sources']);
    }
}
