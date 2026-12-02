<?php

declare(strict_types=1);

namespace App\Tests\Integration;

use App\Application\Write\IngestArticle\IngestArticleCommand;
use App\Application\Write\IngestArticle\IngestArticleHandler;

final class IngestArticleHandlerTest extends DatabaseTestCase
{
    public function testSkipReasons(): void
    {
        $handler = self::getContainer()->get(IngestArticleHandler::class);
        $command = static fn (string $link, string $title = 'Goma : reprise des vols') => new IngestArticleCommand(
            $title,
            'Les vols reprennent à l’aéroport de Goma.',
            'radiookapi',
            $link,
            indexInMl: false,
        );

        $saved = $handler($command('https://radiookapi.net/goma-vols?utm_source=wa'));
        $sameLink = $handler($command('http://www.radiookapi.net/goma-vols/'));

        self::assertSame('saved', $saved['status']);
        self::assertSame('https://radiookapi.net/goma-vols', $saved['article']->link());
        self::assertSame(['status' => 'skipped', 'reason' => 'link_exists'], $sameLink);
        self::assertSame(1, (int) $this->db->fetchOne('SELECT COUNT(*) FROM articles'));
    }

    public function testSameTitleFromTheSameMediaIsOneArticle(): void
    {
        $handler = self::getContainer()->get(IngestArticleHandler::class);
        $make = static fn (string $link, string $source = '7sur7_cd') => new IngestArticleCommand(
            'Sud-Kivu : 8 structures sanitaires fermées à cause des combats',
            'Huit structures sanitaires sont fermées ou délocalisées à Kalehe et Kabare.',
            $source,
            $link,
            indexInMl: false,
        );

        self::assertSame('saved', $handler($make('https://7sur7.cd/index.php/2026/11/25/sud-kivu-8-structures'))['status']);
        self::assertSame('link_exists', $handler($make('https://7sur7.cd/2026/11/25/sud-kivu-8-structures'))['reason'] ?? null);
        self::assertSame('same_title', $handler($make('https://7sur7.cd/2026/11/25/sud-kivu-8-structures-0'))['reason'] ?? null);
        self::assertSame('saved', $handler($make('https://actualite.cd/2026/11/25/sud-kivu-8', 'actualite_cd'))['status'], 'autre média : recoupement, pas doublon');
    }

    public function testCleanupCommandRemovesJunkAndDuplicates(): void
    {
        $insert = fn (string $title, string $link, string $source = 'mediacongo', string $date = '2026-11-30T10:00:00+00:00') => $this->db->executeStatement(
            'INSERT INTO articles (title, content, source_id, link, hash, categories, published_at, created_at) VALUES (:t, :c, :s, :l, md5(:l), :cat, :p, now())',
            ['t' => $title, 'c' => str_repeat('Contenu de l’article. ', 10), 's' => $source, 'l' => $link, 'cat' => '[]', 'p' => $date],
        );
        $insert('Petites annonces | mediacongo.net', 'https://mediacongo.net/annonce-mediacongo-1.html');
        $insert('Kinshasa : le prix du carburant baisse', 'https://mediacongo.net/article-actualite-1_prix.html');
        $insert('Kinshasa : le prix du carburant baisse', 'https://mediacongo.net/article-actualite-1_prix-0.html');
        $insert('Adoption du budget 2012', 'https://radiookapi.net/2012/07/05/budget', 'radiookapi', '2012-07-05T10:00:00+00:00');

        $tester = new \Symfony\Component\Console\Tester\CommandTester((new \Symfony\Bundle\FrameworkBundle\Console\Application(self::$kernel))->find('app:articles:cleanup'));
        $tester->execute(['--max-age-days' => '365']);
        self::assertStringContainsString('3 article(s) sur 4', $tester->getDisplay());
        self::assertSame(4, (int) $this->db->fetchOne('SELECT COUNT(*) FROM articles'), 'aperçu : rien supprimé');

        $tester->execute(['--max-age-days' => '365', '--apply' => true]);
        self::assertSame(['Kinshasa : le prix du carburant baisse'], $this->db->fetchFirstColumn('SELECT title FROM articles'));
    }
}
