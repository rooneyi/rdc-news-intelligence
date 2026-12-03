<?php

declare(strict_types=1);

namespace App\Tests\Integration;

use App\Application\Intelligence\IntelligenceService;
use App\Application\Veille\DigestBuilder;

final class IntelligenceTest extends DatabaseTestCase
{
    private IntelligenceService $intel;

    protected function setUp(): void
    {
        parent::setUp();
        $this->intel = self::getContainer()->get(IntelligenceService::class);
    }

    private function at(string $modifier): string
    {
        return (new \DateTimeImmutable($modifier))->format('Y-m-d H:i:s');
    }

    private function seedMpoxSpike(): void
    {
        // Semaine courante : 7 articles santé au Sud-Kivu ; les 4 semaines précédentes : 1 seul.
        for ($i = 0; $i < 7; ++$i) {
            $this->insertArticle([
                'title' => "Mpox à Kamituga : l'OMS et l'INSP signalent de nouveaux cas ($i)",
                'provinces' => ',SK,',
                'themes' => ',sante,',
                'source_id' => 0 === $i % 2 ? 'radio_maendeleo' : 'actualite_cd',
                'published_ts' => $this->at("-$i hours"),
            ]);
        }
        $this->insertArticle(['title' => 'Bukavu : campagne de vaccination', 'provinces' => ',SK,', 'themes' => ',sante,', 'published_ts' => $this->at('-20 days')]);
    }

    public function testCoverageSpikeIsASignal(): void
    {
        $this->seedMpoxSpike();

        $signals = $this->intel->signals();
        $first = $signals[0] ?? null;

        self::assertNotNull($first);
        self::assertSame('SK', $first['province']);
        self::assertSame('sante', $first['theme']);
        self::assertSame(7, $first['count']);
        self::assertContains($first['level'], ['fort', 'nouveau']);
        self::assertCount(3, $first['articles']);
    }

    public function testFewArticlesAreNotASignal(): void
    {
        $this->insertArticle(['title' => 'Kinshasa : un article', 'provinces' => ',KN,', 'themes' => ',politique,']);
        $this->insertArticle(['title' => 'Kinshasa : un autre', 'provinces' => ',KN,', 'themes' => ',politique,']);

        self::assertSame([], $this->intel->signals());
    }

    public function testActorsAreCountedWithTrend(): void
    {
        $this->seedMpoxSpike();
        $this->insertArticle(['title' => 'Rutshuru : le M23 avance', 'provinces' => ',NK,', 'published_ts' => $this->at('-40 days')]);

        $actors = [];
        foreach ($this->intel->actors(30) as $a) {
            $actors[$a['code']] = $a;
        }

        self::assertSame(7, $actors['oms']['count']);
        self::assertSame('nouveau', $actors['oms']['trend']);
        self::assertSame(0, $actors['m23']['count']);
        self::assertSame(1, $actors['m23']['previous']);
        self::assertSame('baisse', $actors['m23']['trend']);
    }

    public function testBlindSpots(): void
    {
        $this->seedMpoxSpike();
        $this->insertArticle(['title' => 'Bunia : marché', 'provinces' => ',IT,', 'source_id' => 'radiookapi']);

        $spots = $this->intel->blindSpots(30);
        $byCode = array_column($spots['provinces'], null, 'code');

        self::assertSame('silence', $byCode['MN']['status']);
        self::assertSame('source_unique', $byCode['IT']['status']);
        self::assertSame(2, $byCode['SK']['sources']);
        self::assertGreaterThanOrEqual(23, $spots['silent']);
    }

    public function testRumoursAreClusteredAndMasked(): void
    {
        $this->seedMpoxSpike();
        foreach ([
            'Est-ce vrai que la mpox tue beaucoup à Kamituga ? appelez +243 812 345 678',
            'mpox Kamituga c’est vrai ?',
            'Il y a vraiment la mpox à Kamituga ?',
            'Le prix du carburant augmente à Lubumbashi ?',
        ] as $i => $question) {
            $this->db->insert('check_requests', [
                'query' => $question,
                'channel' => 'whatsapp',
                'status' => 'answered',
                'created_at' => $this->at("-$i hours"),
            ]);
        }

        $rumours = $this->intel->rumours(7, 2);

        self::assertCount(1, $rumours);
        self::assertSame(3, $rumours[0]['count']);
        self::assertSame('documente', $rumours[0]['corpus']['status']);
        self::assertStringNotContainsString('812', json_encode($rumours, JSON_UNESCAPED_UNICODE));
        self::assertSame(3, $rumours[0]['people']);
    }

    public function testSamePersonCountsOnceAndPublishedRumourIsMasked(): void
    {
        foreach (['mpox Kamituga c’est vrai ?', 'mpox Kamituga vrai ?'] as $i => $q) {
            $this->db->insert('check_requests', ['query' => $q, 'channel' => 'whatsapp', 'status' => 'answered', 'created_at' => $this->at("-$i hours"), 'chat_hash' => 'abc', 'coverage' => 'aucun_article']);
        }
        $r = $this->intel->rumours(7, 2);
        self::assertSame(2, $r[0]['count']);
        self::assertSame(1, $r[0]['people']);
        self::assertSame('aucun_article', $r[0]['botCoverage']);

        $id = $this->intel->publishRumour('La mpox à Kamituga ? Contact +243 812 345 678', 'Aucun média suivi ne le rapporte.', 'aucun_article', [], 3);
        $pub = $this->intel->publishedRumours();
        self::assertSame($id, $pub[0]['id']);
        self::assertStringNotContainsString('812', $pub[0]['question']);
        self::assertTrue($this->intel->unpublishRumour($id));
        self::assertSame([], $this->intel->publishedRumours());
    }

    public function testDigestIncludesSignals(): void
    {
        $this->seedMpoxSpike();
        $digest = self::getContainer()->get(DigestBuilder::class);

        $data = $digest->build(7);
        $text = $digest->toText($data);

        self::assertNotEmpty($data['signals']);
        self::assertStringContainsString('Signaux de la semaine', $text);
        self::assertStringContainsString('Sud-Kivu', $text);
    }

    public function testPrivacyPurgeEmptiesOldMessagesOnly(): void
    {
        $this->db->insert('check_requests', ['query' => 'ancien message', 'channel' => 'whatsapp', 'status' => 'answered', 'created_at' => $this->at('-100 days'), 'chat_hash' => 'h']);
        $this->db->insert('check_requests', ['query' => 'récent', 'channel' => 'whatsapp', 'status' => 'answered', 'created_at' => $this->at('-2 days'), 'chat_hash' => 'h']);
        $tester = new \Symfony\Component\Console\Tester\CommandTester((new \Symfony\Bundle\FrameworkBundle\Console\Application(self::$kernel))->find('app:privacy:purge'));
        $tester->execute([]);
        self::assertSame(['', 'récent'], $this->db->fetchFirstColumn('SELECT query FROM check_requests ORDER BY created_at'));
        self::assertSame(1, (int) $this->db->fetchOne('SELECT COUNT(*) FROM check_requests WHERE chat_hash IS NULL'));
    }

}
