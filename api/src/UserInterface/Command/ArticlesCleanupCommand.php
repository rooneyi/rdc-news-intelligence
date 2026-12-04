<?php

declare(strict_types=1);

namespace App\UserInterface\Command;

use App\Crawler\ArticleQuality;
use App\Domain\Shared\CanonicalUrl;
use Doctrine\DBAL\Connection;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * Nettoie la base avec les règles actuelles de la collecte : pages qui ne sont pas des articles,
 * doublons d'un même média (même lien canonique ou même titre) et, en option, pages trop anciennes.
 * Sans --apply, affiche seulement ce qui serait supprimé.
 */
#[AsCommand(name: 'app:articles:cleanup', description: 'Supprime les non-articles, doublons et pages trop anciennes (aperçu sans --apply)')]
final class ArticlesCleanupCommand extends Command
{
    public function __construct(private readonly Connection $db, private readonly \App\Domain\Source\SourceRepository $sources)
    {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addOption('apply', null, InputOption::VALUE_NONE, 'Supprimer réellement')
            ->addOption('max-age-days', null, InputOption::VALUE_REQUIRED, 'Supprimer aussi les articles publiés avant ce nombre de jours (0 = garder)', '0');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $maxAge = max(0, (int) $input->getOption('max-age-days'));
        $oldest = $maxAge > 0 ? (new \DateTimeImmutable())->modify("-$maxAge days") : null;

        $kinds = [];
        foreach ($this->sources->all() as $s) {
            $kinds[$s->id()] = $s->kind();
        }
        $rows = $this->db->fetchAllAssociative('SELECT id, source_id, title, content, link, published_at FROM articles ORDER BY id');
        $delete = [];
        $reasons = [];
        $seenLink = [];
        $seenTitle = [];
        foreach ($rows as $r) {
            $id = (int) $r['id'];
            $reason = ArticleQuality::reject((string) $r['title'], (string) $r['content'], $r['link'])
                ?? ArticleQuality::rejectForSource($kinds[(string) $r['source_id']] ?? 'media', (string) $r['title'], (string) $r['content']);
            if (null === $reason && null !== $r['link']) {
                $key = $r['source_id'].'|'.CanonicalUrl::normalize((string) $r['link']);
                $reason = isset($seenLink[$key]) ? 'doublon_lien' : null;
                $seenLink[$key] = true;
            }
            if (null === $reason && null !== $r['source_id']) {
                $key = $r['source_id'].'|'.mb_strtolower(trim((string) $r['title']));
                $reason = isset($seenTitle[$key]) ? 'doublon_titre' : null;
                $seenTitle[$key] = true;
            }
            if (null === $reason && null !== $oldest && null !== $r['published_at']) {
                try {
                    if (new \DateTimeImmutable((string) $r['published_at']) < $oldest) {
                        $reason = 'trop_ancien';
                    }
                } catch (\Exception) {
                }
            }
            if (null !== $reason) {
                $delete[] = $id;
                $reasons[$reason] = ($reasons[$reason] ?? 0) + 1;
            }
        }

        arsort($reasons);
        $io->table(['Raison', 'Articles'], array_map(null, array_keys($reasons), array_values($reasons)));
        $io->writeln(sprintf('%d article(s) sur %d à supprimer.', count($delete), count($rows)));
        if ([] === $delete || !$input->getOption('apply')) {
            if ([] !== $delete) {
                $io->note('Aperçu seulement : relancer avec --apply pour supprimer.');
            }

            return Command::SUCCESS;
        }

        $done = 0;
        foreach (array_chunk($delete, 500) as $chunk) {
            $done += (int) $this->db->executeStatement('DELETE FROM articles WHERE id IN (?)', [$chunk], [\Doctrine\DBAL\ArrayParameterType::INTEGER]);
        }
        $io->success(sprintf('%d article(s) supprimé(s).', $done));

        return Command::SUCCESS;
    }
}
