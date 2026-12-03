<?php

declare(strict_types=1);

namespace App\Tests\Unit\Messaging;

use App\Application\Messaging\ClaimMatcher;
use App\Domain\Article\Article;
use PHPUnit\Framework\TestCase;

final class ClaimMatcherTest extends TestCase
{
    private static function article(string $title, string $content, string $lang = 'fr', array $provinces = []): Article
    {
        $a = Article::create($title, $content, 'src', 'https://ex.test/'.md5($title), lang: $lang);
        $a->applyContext(['lang' => $lang, 'provinces' => $provinces]);

        return $a;
    }

    public function testInventedRumourDoesNotMatchANeighbouringStory(): void
    {
        // Cas réel : une rumeur inventée était « servie » par un article sur des frais scolaires à Luozi.
        $claim = 'Le gouvernement va distribuer 500 dollars à chaque étudiant de Lubumbashi demain';
        $luozi = self::article('Luozi : des élèves de plusieurs écoles dans la rue pour contester les frais scolaires', 'Les élèves de Luozi ont manifesté contre les frais.', 'fr', ['KC']);
        $bancs = self::article('Lubumbashi : le Service national dote trois autres écoles de 2 500 bancs-pupitres', 'À Lubumbashi, trois écoles reçoivent des bancs.', 'fr', ['HK']);

        self::assertSame('autre lieu', ClaimMatcher::reject($claim, 'fr', ['Lubumbashi'], ['HK'], $luozi, 0.66));
        self::assertSame('chiffre absent (500)', ClaimMatcher::reject($claim, 'fr', ['Lubumbashi'], ['HK'], $bancs, 0.66));
    }

    public function testSameFactInAnotherCityIsRejected(): void
    {
        $goma = self::article('Santé : un cas d’Ebola signalé à Goma', 'Un cas d’Ebola a été confirmé à Goma.', 'fr', ['NK']);
        self::assertSame('autre lieu', ClaimMatcher::reject('Ebola est revenu à Bunia ?', 'fr', ['Bunia'], ['IT'], $goma, 0.72));
    }

    public function testRealMatchIsKept(): void
    {
        $a = self::article('Ituri : Ebola confirmé à Bunia, riposte lancée', 'Le ministère confirme un cas d’Ebola à Bunia.', 'fr', ['IT']);
        self::assertNull(ClaimMatcher::reject('Ebola est revenu à Bunia ?', 'fr', ['Bunia'], ['IT'], $a, 0.71));
    }

    public function testNoSharedSubjectWordIsRejected(): void
    {
        $a = self::article('Bunia : reprise des cours dans les écoles', 'Les écoles de Bunia rouvrent lundi.', 'fr', ['IT']);
        self::assertSame('aucun mot de fond commun', ClaimMatcher::reject('Ebola est revenu à Bunia ?', 'fr', ['Bunia'], ['IT'], $a, 0.64));
    }

    public function testCrossLingualNeedsMoreMeaning(): void
    {
        $sw = self::article('Ebola yarejea Bunia', 'Wizara ya afya imethibitisha Ebola mjini Bunia.', 'sw', ['IT']);
        self::assertNull(ClaimMatcher::reject('Ebola est revenu à Bunia ?', 'fr', ['Bunia'], ['IT'], $sw, 0.70));
        self::assertNotNull(ClaimMatcher::reject('Ebola est revenu à Bunia ?', 'fr', ['Bunia'], ['IT'], $sw, 0.61));
    }

    public function testNumericWordsInArticleDoNotBreakMatching(): void
    {
        $a = self::article('Ebola 2026 : Bunia confirme un nouveau cas', 'En 2026, Ebola touche Bunia.', 'fr', ['IT']);
        self::assertNull(ClaimMatcher::reject('Ebola est revenu à Bunia ?', 'fr', ['Bunia'], ['IT'], $a, 0.70));
    }

    public function testOneNameAloneIsNotTheSameFact(): void
    {
        $a = self::article('Service public : Félix Tshisekedi appelle à la fin des tracasseries administratives', 'Le président a parlé aux agents.', 'fr');
        self::assertSame('trop peu de mots communs', ClaimMatcher::reject('Tshisekedi a dissous le parlement', 'fr', [], [], $a, 0.70));
    }

    public function testPlaceCitedOnlyDeepInTheArticleDoesNotCount(): void
    {
        $a = self::article('Santé : un cas d’Ebola signalé à Goma', 'Un cas confirmé à Goma. '.str_repeat('Contexte régional et sanitaire. ', 40).'Un ancien foyer existait à Bunia.', 'fr', ['NK']);
        self::assertSame('autre lieu', ClaimMatcher::reject('Ebola est revenu à Bunia ?', 'fr', ['Bunia'], ['IT'], $a, 0.75));
    }

    public function testProvinceNamedInTheClaimCoversItsTowns(): void
    {
        $a = self::article('Ebola : un nouveau cas confirmé à Mambasa', 'Un cas d’Ebola confirmé à Mambasa.', 'fr', ['IT']);
        self::assertNull(ClaimMatcher::reject('Ebola en Ituri ?', 'fr', ['Ituri'], ['IT'], $a, 0.70));
        // Une ville citée ne s'étend pas à toute sa province.
        self::assertSame('autre lieu', ClaimMatcher::reject('Ebola à Bunia ?', 'fr', ['Bunia'], ['IT'], $a, 0.75));
    }

    public function testTitleAnchoring(): void
    {
        $pweto = self::article('Choléra : 85 cas dont 12 décès en deux semaines à Pweto', 'Le Haut-Katanga renforce la riposte.', 'fr', ['HK']);
        self::assertTrue(ClaimMatcher::anchoredInTitle('Choléra à Pweto', ['Pweto'], $pweto));
        $fayulu = self::article('Mort de Manassé Lomboto : Fayulu réclame des poursuites', 'Martin Fayulu demande une enquête.', 'fr');
        self::assertFalse(ClaimMatcher::anchoredInTitle('Fayulu est mort', [], $fayulu), 'sans lieu, le titre ne suffit pas');
    }

    public function testSameGraveEventIsRequired(): void
    {
        $lomboto = self::article('Mort de Manassé Lomboto : Fayulu réclame des poursuites', 'Martin Fayulu réclame une enquête.', 'fr');
        self::assertNull(ClaimMatcher::reject('Fayulu est mort', 'fr', [], [], $lomboto, 0.72), 'les mots ne suffisent pas à l’écarter…');
        $dialogue = self::article('Félix Tshisekedi annonce un dialogue national inclusif', 'Le président Tshisekedi appelle au dialogue.', 'fr');
        self::assertSame('autre événement', ClaimMatcher::reject('Le président Tshisekedi a été arrêté cette nuit', 'fr', [], [], $dialogue, 0.76));
        self::assertSame(['mort'], ClaimMatcher::events('Fayulu est décédé'));
        self::assertSame(['arrestation'], ClaimMatcher::events('Kabila interpellé à Lubumbashi'));
        self::assertSame([], ClaimMatcher::events('Les écoles rouvrent à Goma'));
    }

    public function testNumbersIgnoreThousandSeparators(): void
    {
        self::assertSame(['2500', '2026'], ClaimMatcher::numbers('2 500 bancs en 2026 à 10:30'));
        $a = self::article('Haut-Katanga : 2.500 bancs-pupitres distribués', 'Distribution de 2 500 bancs.', 'fr', ['HK']);
        self::assertNull(ClaimMatcher::reject('2500 bancs distribués au Haut-Katanga ?', 'fr', [], [], $a, 0.70));
    }
}
