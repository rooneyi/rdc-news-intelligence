<?php

declare(strict_types=1);

namespace App\UserInterface\Command;

use App\Infrastructure\Messaging\TelegramClient;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

#[AsCommand(name: 'app:telegram:webhook', description: 'Branche le bot Telegram sur ce serveur (setWebhook) et affiche son état')]
final class TelegramWebhookCommand extends Command
{
    public function __construct(
        private readonly TelegramClient $telegram,
        #[Autowire('%env(default::DEFAULT_URI)%')]
        private readonly ?string $publicUrl = null,
        #[Autowire('%env(default::TELEGRAM_WEBHOOK_SECRET)%')]
        private readonly ?string $secret = null,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addOption('url', null, InputOption::VALUE_REQUIRED, 'Adresse publique du site (sinon DEFAULT_URI)')
            ->addOption('status', null, InputOption::VALUE_NONE, 'Afficher seulement l’état du webhook')
            ->addOption('delete', null, InputOption::VALUE_NONE, 'Débrancher le webhook');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        if (!$this->telegram->isConfigured()) {
            $output->writeln('<error>TELEGRAM_BOT_TOKEN manquant dans la configuration.</error>');

            return Command::FAILURE;
        }
        $me = $this->telegram->call('getMe', []);
        if (true !== ($me['ok'] ?? false)) {
            $output->writeln('<error>Jeton refusé par Telegram : '.($me['description'] ?? '?').'</error>');

            return Command::FAILURE;
        }
        $output->writeln(sprintf('Bot : @%s (lit les messages de groupe : %s)', $me['result']['username'] ?? '?', ($me['result']['can_read_all_group_messages'] ?? false) ? 'oui' : 'non — /setprivacy → Disable chez @BotFather'));

        if ($input->getOption('delete')) {
            $r = $this->telegram->call('deleteWebhook', []);
            $output->writeln(true === ($r['ok'] ?? false) ? 'Webhook débranché.' : 'Échec : '.($r['description'] ?? '?'));

            return Command::SUCCESS;
        }
        if (!$input->getOption('status')) {
            $base = rtrim((string) ($input->getOption('url') ?: $this->publicUrl), '/');
            if (!str_starts_with($base, 'https://')) {
                $output->writeln('<error>Telegram exige une adresse https (option --url ou DEFAULT_URI).</error>');

                return Command::FAILURE;
            }
            if (strlen(trim((string) $this->secret)) < 16) {
                $output->writeln('<error>TELEGRAM_WEBHOOK_SECRET manquant ou trop court (16 caractères au moins).</error>');

                return Command::FAILURE;
            }
            $r = $this->telegram->call('setWebhook', [
                'url' => $base.'/api/v1/webhooks/telegram',
                'secret_token' => trim((string) $this->secret),
                'allowed_updates' => ['message'],
                'drop_pending_updates' => true,
            ]);
            $output->writeln(true === ($r['ok'] ?? false) ? 'Webhook branché sur '.$base.'/api/v1/webhooks/telegram' : 'Échec : '.($r['description'] ?? '?'));
        }
        $info = $this->telegram->call('getWebhookInfo', []);
        $res = $info['result'] ?? [];
        $output->writeln(sprintf('URL : %s · en attente : %d%s', $res['url'] ?? '—', (int) ($res['pending_update_count'] ?? 0), isset($res['last_error_message']) ? ' · dernière erreur : '.$res['last_error_message'] : ''));

        return Command::SUCCESS;
    }
}
