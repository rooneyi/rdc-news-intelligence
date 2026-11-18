<?php

declare(strict_types=1);

namespace App\UserInterface\Command;

use App\Application\Veille\DigestBuilder;
use App\Domain\Veille\Notifier;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

#[AsCommand(
    name: 'app:veille:digest',
    description: 'Produit la note de veille (texte ou JSON) et peut l’envoyer sur WhatsApp ou un webhook',
)]
final class VeilleDigestCommand extends Command
{
    public function __construct(
        private readonly DigestBuilder $digest,
        private readonly Notifier $notifier,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addOption('days', null, InputOption::VALUE_REQUIRED, 'Période en jours', '7')
            ->addOption('province', null, InputOption::VALUE_REQUIRED, 'Code ou nom de province (NK, Goma…)')
            ->addOption('theme', null, InputOption::VALUE_REQUIRED, 'Thème (securite, sante…)')
            ->addOption('summary', null, InputOption::VALUE_NONE, 'Ajouter une synthèse rédigée par le RAG')
            ->addOption('json', null, InputOption::VALUE_NONE, 'Sortie JSON')
            ->addOption('whatsapp', null, InputOption::VALUE_REQUIRED, 'Envoyer à ce chat WhatsApp (ex. 243XXXXXXXXX@s.whatsapp.net)')
            ->addOption('webhook', null, InputOption::VALUE_REQUIRED, 'Envoyer à ce webhook https');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $province = $input->getOption('province');
        if (is_string($province) && null !== ($code = \App\Domain\Rdc\RdcCatalog::findProvince($province))) {
            $province = $code;
        }
        $data = $this->digest->build(
            (int) $input->getOption('days'),
            is_string($province) ? $province : null,
            is_string($input->getOption('theme')) ? $input->getOption('theme') : null,
            (bool) $input->getOption('summary'),
        );
        $text = $this->digest->toText($data);
        $output->writeln($input->getOption('json')
            ? (json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: '{}')
            : $text);

        $ok = true;
        if (is_string($wa = $input->getOption('whatsapp')) && '' !== $wa) {
            $ok = $this->notifier->send('whatsapp', $wa, $text) && $ok;
        }
        if (is_string($wh = $input->getOption('webhook')) && '' !== $wh) {
            $ok = $this->notifier->send('webhook', $wh, $text, ['digest' => $data]) && $ok;
        }

        return $ok ? Command::SUCCESS : Command::FAILURE;
    }
}
