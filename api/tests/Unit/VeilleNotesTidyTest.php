<?php

declare(strict_types=1);

namespace App\Tests\Unit;

use App\Application\Veille\VeilleNotes;
use App\Domain\Article\Article;
use PHPUnit\Framework\TestCase;

final class VeilleNotesTidyTest extends TestCase
{
    public function testKeepsThreeFactsAndTheWatchSection(): void
    {
        $raw = "L'ESSENTIEL\n1. Un.\n\n2. Deux.\n3. Trois.\n4. Quatre.\n5. Cinq.\nÀ SURVEILLER\n- Les prix.";
        self::assertSame("L'ESSENTIEL\n1. Un.\n2. Deux.\n3. Trois.\n\nÀ SURVEILLER\n- Les prix.", VeilleNotes::tidy($raw));
    }

    public function testSensitiveThemesComeBeforeUnthemedNews(): void
    {
        $mk = static function (string $t, array $themes, string $sens = 'normal'): Article {
            $a = Article::create($t, 'Texte.', 's', 'https://ex.test/'.md5($t));
            $a->applyContext(['themes' => $themes, 'provinces' => ['NK'], 'sensitivity' => $sens]);

            return $a;
        };
        $foot = $mk('Football : victoire 2-0', []);
        $ebola = $mk('Ebola : nouveaux cas', ['sante'], 'high');
        $prix = $mk('Hausse du prix du carburant', ['economie']);
        $lois = $mk('Assemblée : vote d’une loi', ['politique']);
        $picked = VeilleNotes::pick([$foot, $prix, $ebola, $lois], 3);
        self::assertSame([$ebola, $prix, $lois], $picked);
    }
}
