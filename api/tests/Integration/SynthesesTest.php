<?php

declare(strict_types=1);

namespace App\Tests\Integration;

use App\Application\Messaging\Gateways;
use App\Application\Trust\StorySummaries;
use App\Application\Veille\StoryMatcher;
use App\Application\Veille\VeilleNotes;
use App\Domain\Article\ArticleRepository;
use App\Domain\Port\MlClientInterface;
use App\Domain\Source\SourceRepository;
use App\Domain\Veille\VeilleReadModel;
use Psr\Log\NullLogger;
use Symfony\Component\Cache\Adapter\ArrayAdapter;

/** Synthèses rédigées par le modèle : faits recoupés et notes de veille (modèle simulé). */
final class SynthesesTest extends DatabaseTestCase
{
    /** @var list<array{mode: string, items: array<mixed>, scope: string}> */
    private array $calls = [];

    private function ml(bool $up = true): MlClientInterface
    {
        $ml = $this->createStub(MlClientInterface::class);
        $ml->method('summarize')->willReturnCallback(function (string $mode, array $items, string $lang = 'fr', string $scope = '') use ($up): array {
            $this->calls[] = ['mode' => $mode, 'items' => $items, 'scope' => $scope];

            return $up ? ['text' => "Synthèse $mode de ".count($items).' article(s).', 'model' => 'test'] : ['error' => 'down'];
        });

        return $ml;
    }

    private function notes(bool $up = true): VeilleNotes
    {
        $c = self::getContainer();

        return new VeilleNotes($this->db, $c->get(VeilleReadModel::class), $c->get(SourceRepository::class), $this->ml($up), $c->get(Gateways::class), new ArrayAdapter(), new NullLogger());
    }

    private function summaries(): StorySummaries
    {
        $c = self::getContainer();

        return new StorySummaries($this->db, $c->get(StoryMatcher::class), $c->get(ArticleRepository::class), $c->get(SourceRepository::class), $this->ml(), new ArrayAdapter());
    }

    public function testProvinceNoteIsWrittenOnceAndServed(): void
    {
        for ($i = 0; $i < 4; ++$i) {
            $this->insertArticle(['title' => "Goma : reprise des cours dans les écoles ($i)", 'provinces' => ',NK,', 'published_ts' => (new \DateTimeImmutable("-$i hours"))->format('Y-m-d H:i:s')]);
        }
        $notes = $this->notes();

        self::assertSame(1, $notes->refreshDue(5)['written']);
        self::assertSame(0, $notes->refreshDue(5)['written'], 'la note du jour existe déjà');
        self::assertSame('Nord-Kivu', $this->calls[0]['scope']);

        $note = $notes->latest('NK');
        self::assertNotNull($note);
        self::assertStringContainsString('Synthèse digest', $note['text']);
        self::assertCount(4, $note['articles']);
        self::assertStringContainsString('Rédigée par l’IA', $notes->toMessage($note));

        $notes->subscribe('telegram', '42', 'NK');
        $notes->subscribe('telegram', '42', 'NK');
        self::assertSame(['NK'], $notes->subscriptions('telegram', '42'));
        self::assertSame(1, $notes->unsubscribeAll('telegram', '42'));
    }

    public function testModelDownPausesWithoutWriting(): void
    {
        for ($i = 0; $i < 4; ++$i) {
            $this->insertArticle(['title' => "Kindu : inondations ($i)", 'provinces' => ',MN,']);
        }
        $notes = $this->notes(false);

        self::assertSame('modèle indisponible', $notes->refreshDue(5)['error'] ?? null);
        self::assertSame('pause', $notes->refreshDue(5)['error'] ?? null);
        self::assertNull($notes->latest('MN'));
    }

    public function testCorroboratedFactGetsOneSummaryPerMedia(): void
    {
        $a = $this->insertArticle(['title' => 'Kinshasa : le gouvernement annonce la gratuité de la maternité', 'source_id' => 'actualite_cd']);
        $this->insertArticle(['title' => 'Kinshasa : gratuité de la maternité annoncée par le gouvernement', 'source_id' => 'radio_okapi']);
        $this->insertArticle(['title' => 'Gratuité de la maternité : le gouvernement annonce la mesure à Kinshasa', 'source_id' => 'radio_okapi']);
        $s = $this->summaries();

        $r = $s->refreshRecent(3);
        self::assertSame(1, $r['done']);
        self::assertCount(2, $this->calls[0]['items'], 'un article par média');
        self::assertNotNull($s->lookup([$a, $a + 1, $a + 2]));

        $single = $this->insertArticle(['title' => 'Lubumbashi : un fait isolé sans reprise', 'source_id' => 'actualite_cd']);
        self::assertSame('skip', $s->summarize(self::getContainer()->get(ArticleRepository::class)->find($single)));
    }
}
