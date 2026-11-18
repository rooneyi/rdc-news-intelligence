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
}
