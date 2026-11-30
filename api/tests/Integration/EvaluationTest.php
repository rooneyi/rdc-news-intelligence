<?php

declare(strict_types=1);

namespace App\Tests\Integration;

use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Component\Console\Tester\CommandTester;

final class EvaluationTest extends DatabaseTestCase
{
    public function testExportThenEvaluate(): void
    {
        $this->insertArticle(['title' => 'Rutshuru : affrontements', 'provinces' => ',NK,', 'themes' => ',securite,', 'lang' => 'fr', 'tone' => 'negative', 'source_id' => 'a']);
        $this->insertArticle(['title' => 'Bukavu : marché rouvert', 'provinces' => ',SK,', 'themes' => ',economie,', 'lang' => 'fr', 'tone' => 'neutral', 'source_id' => 'b']);
        $dir = sys_get_temp_dir().'/rdc-eval-'.bin2hex(random_bytes(4));
        $app = new Application(self::$kernel);

        $export = new CommandTester($app->find('app:eval:export'));
        self::assertSame(0, $export->execute(['--size' => '10', '--pairs' => '4', '--dir' => $dir]));
        self::assertFileExists("$dir/articles.csv");

        // Annotation : la première ligne est juste, la seconde se trompe sur la province.
        $lines = file("$dir/articles.csv", FILE_IGNORE_NEW_LINES);
        foreach ($lines as $i => $line) {
            if (0 === $i) {
                continue;
            }
            $gold = str_contains($line, 'Rutshuru') ? 'fr,NK,securite,negative' : 'fr,KN,economie,neutral';
            $lines[$i] = substr($line, 0, -3).$gold;
        }
        file_put_contents("$dir/articles.csv", implode("\n", $lines)."\n");

        $run = new CommandTester($app->find('app:eval:run'));
        self::assertSame(0, $run->execute(['--dir' => $dir, '--report' => "$dir/rapport.md"]));
        $report = (string) file_get_contents("$dir/rapport.md");

        self::assertStringContainsString('| Provinces (micro) | 2 | 50,0 % | 50,0 % | 50,0 % |', $report);
        self::assertStringContainsString('| Langue | 2 |', $report);
    }
}
