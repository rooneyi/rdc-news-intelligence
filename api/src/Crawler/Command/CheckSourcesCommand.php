<?php

declare(strict_types=1);

namespace App\Crawler\Command;

use App\Crawler\CrawlRunner;
use App\Domain\Source\SourceRepository;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Helper\Table;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

#[AsCommand(
    name: 'app:sources:check',
    description: 'Teste chaque source du catalogue (flux trouvé, articles lisibles, dates) sans rien enregistrer',
)]
final class CheckSourcesCommand extends Command
{
    public function __construct(
        private readonly SourceRepository $sources,
        private readonly CrawlRunner $runner,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addOption('all', null, InputOption::VALUE_NONE, 'Inclure les sources désactivées')
            ->addOption('source', null, InputOption::VALUE_REQUIRED, 'Tester une seule sourceId')
            ->addOption('json', null, InputOption::VALUE_NONE, 'Sortie JSON');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $list = $input->getOption('all') ? $this->sources->all() : $this->sources->allEnabled();
        $only = $input->getOption('source');
        if (is_string($only) && '' !== $only) {
            $list = array_values(array_filter($this->sources->all(), static fn ($s) => $s->id() === $only));
        }

        $rows = [];
        $ok = 0;
        foreach ($list as $source) {
            $t = microtime(true);
            try {
                [$articles, $mode] = $this->runner->collect($source, 3);
                $error = null;
            } catch (\Throwable $e) {
                [$articles, $mode, $error] = [[], 'erreur', $e->getMessage()];
            }
            $withDate = count(array_filter($articles, static fn ($a) => null !== $a['publishedAt']));
            $avgLen = [] === $articles ? 0 : (int) (array_sum(array_map(static fn ($a) => mb_strlen($a['content']), $articles)) / count($articles));
            $status = [] === $articles ? 'ÉCHEC' : ($avgLen < 300 ? 'FAIBLE' : 'OK');
            if ('OK' === $status) {
                ++$ok;
            }
            $rows[] = [
                'sourceId' => $source->id(),
                'enabled' => $source->isEnabled(),
                'status' => $status,
                'mode' => $mode,
                'articles' => count($articles),
                'withDate' => $withDate,
                'avgChars' => $avgLen,
                'ms' => (int) ((microtime(true) - $t) * 1000),
                'sample' => $articles[0]['title'] ?? null,
                'error' => $error,
            ];
        }

        if ($input->getOption('json')) {
            $output->writeln(json_encode($rows, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: '[]');
        } else {
            $table = new Table($output);
            $table->setHeaders(['source', 'actif', 'état', 'mode', 'art.', 'datés', 'car. moy.', 'ms', 'exemple']);
            foreach ($rows as $r) {
                $table->addRow([
                    $r['sourceId'], $r['enabled'] ? 'oui' : 'non', $r['status'], $r['mode'], $r['articles'],
                    $r['withDate'], $r['avgChars'], $r['ms'], mb_substr((string) ($r['sample'] ?? $r['error'] ?? ''), 0, 50),
                ]);
            }
            $table->render();
            $output->writeln(sprintf('%d/%d sources exploitables. OK = au moins un article de 300 caractères en moyenne.', $ok, count($rows)));
            $output->writeln('Désactivez les sources en ÉCHEC dans config/crawler/sources.json ("enabled": false).');
        }

        return Command::SUCCESS;
    }
}
