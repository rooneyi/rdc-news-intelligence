<?php

declare(strict_types=1);

namespace App\Application\WhatsApp;

use App\Application\Veille\DigestBuilder;
use App\Domain\Check\Channel;
use App\Domain\Check\CheckRequest;
use App\Domain\Check\CheckStore;
use App\Domain\Port\MlClientInterface;
use App\Domain\Rdc\RdcCatalog;
use App\Domain\Veille\WatchRule;
use App\Domain\Veille\WatchRuleRepository;
use App\Infrastructure\Messaging\InboundMessage;
use App\Infrastructure\Messaging\WhapiClient;
use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\RateLimiter\RateLimiterFactory;

/**
 * Assistant WhatsApp : questions écrites ou vocales, abonnements aux alertes, note de veille.
 *
 * Commandes (FR / kiswahili / lingala) :
 *   AIDE · MSAADA · LISALISI            → mode d'emploi
 *   SUIVRE Goma sécurité · FUATILIA …   → alerte (province, thème ou mot-clé)
 *   MES ALERTES                         → liste
 *   STOP · ACHA · TIKA                  → arrêter toutes ses alertes
 *   RÉSUMÉ Nord-Kivu · MUHTASARI …      → note des 7 derniers jours
 * Tout autre message est traité comme une question au corpus.
 */
final class WhatsAppAssistant
{
    private const MAX_RULES_PER_CHAT = 5;

    public function __construct(
        private readonly WhapiClient $whapi,
        private readonly MlClientInterface $ml,
        private readonly WatchRuleRepository $rules,
        private readonly DigestBuilder $digest,
        private readonly CheckStore $checks,
        private readonly LoggerInterface $logger,
        #[Autowire(service: 'limiter.whatsapp')]
        private readonly RateLimiterFactory $limiter,
    ) {
    }

    public function handle(InboundMessage $msg): void
    {
        if (!$this->limiter->create(hash('sha256', $msg->chatId))->consume(1)->isAccepted()) {
            $this->reply($msg, "Vous avez envoyé beaucoup de messages. Réessayez dans quelques minutes, s'il vous plaît.");

            return;
        }

        if ('voice' === $msg->kind) {
            $this->handleVoice($msg);

            return;
        }
        if ('image' === $msg->kind && null === $msg->text) {
            $this->reply($msg, "Je ne lis pas encore les images. Écrivez ou dites en vocal l'information à vérifier (ex. « Est-ce vrai que… ? »).");

            return;
        }
        if (null === $msg->text || '' === trim($msg->text)) {
            $this->reply($msg, self::help());

            return;
        }
        $this->handleText($msg, $msg->text);
    }

    private function handleVoice(InboundMessage $msg): void
    {
        if (null === $msg->mediaUrl) {
            $this->reply($msg, "Je n'ai pas pu récupérer le message vocal. Pouvez-vous l'écrire ?");

            return;
        }
        $audio = $this->whapi->download($msg->mediaUrl);
        if (null === $audio) {
            $this->reply($msg, "Le message vocal est trop long ou n'a pas pu être téléchargé. Essayez un vocal de moins de 2 minutes, ou écrivez votre question.");

            return;
        }
        $ext = str_contains((string) $msg->mediaMime, 'mpeg') ? '.mp3' : (str_contains((string) $msg->mediaMime, 'mp4') ? '.m4a' : '.ogg');
        $t = $this->ml->transcribe($audio, 'voice'.$ext);
        $text = trim((string) ($t['text'] ?? ''));
        if (isset($t['error']) || '' === $text) {
            $this->logger->warning('[WhatsApp] transcription impossible', ['error' => $t['error'] ?? 'vide']);
            $this->reply($msg, "Je n'ai pas compris le message vocal. Pouvez-vous l'écrire, ou parler plus près du téléphone ?");

            return;
        }
        $lang = (string) ($t['language'] ?? '');
        $prob = (float) ($t['language_probability'] ?? 0);
        $note = $prob > 0 && $prob < 0.6 ? ' (transcription incertaine, corrigez-moi si besoin)' : '';
        $this->reply($msg, sprintf('🎙️ J’ai compris%s : « %s »%s', '' !== $lang ? ' ('.$lang.')' : '', mb_substr($text, 0, 500), $note));
        $this->handleText($msg, $text);
    }

    private function handleText(InboundMessage $msg, string $text): void
    {
        $folded = RdcCatalog::fold($text);
        $first = strtok($folded, '-') ?: '';
        $rest = trim(mb_substr($text, mb_strlen(strtok($text, ' ') ?: '')));

        if (in_array($folded, ['aide', 'help', 'menu', 'msaada', 'lisalisi', 'salisa', '?', 'bonjour', 'jambo', 'mbote', 'moyo'], true)) {
            $this->reply($msg, self::help());

            return;
        }
        if (in_array($folded, ['stop', 'arret', 'arreter', 'acha', 'tika', 'desabonner'], true)) {
            $this->unsubscribe($msg);

            return;
        }
        if (in_array($folded, ['mes-alertes', 'alertes', 'liste'], true)) {
            $this->listRules($msg);

            return;
        }
        if (in_array($first, ['suivre', 'fuatilia', 'landa', 'abonner'], true) && '' !== $rest) {
            $this->subscribe($msg, $rest);

            return;
        }
        if (in_array($first, ['resume', 'muhtasari', 'bokuse'], true)) {
            $this->sendDigest($msg, $rest);

            return;
        }

        $this->answer($msg, $text);
    }

    private function answer(InboundMessage $msg, string $question): void
    {
        try {
            $this->checks->save(CheckRequest::create(mb_substr($question, 0, 2000), Channel::Whatsapp));
        } catch (\Throwable) {
        }
        $res = $this->ml->generate($question, 3, 'whatsapp');
        if (isset($res['error'])) {
            $this->reply($msg, "Le service de recherche est momentanément indisponible. Réessayez un peu plus tard.");

            return;
        }
        $this->reply($msg, self::formatAnswer($res));
    }

    /** @param array<string, mixed> $res */
    public static function formatAnswer(array $res): string
    {
        $summary = trim((string) ($res['summary'] ?? ''));
        if (mb_strlen($summary) > 1300) {
            $summary = rtrim(mb_substr($summary, 0, 1300)).'…';
        }
        $lines = ['' !== $summary ? $summary : "Je n'ai pas trouvé d'article suffisamment lié à cette question."];
        $sources = array_slice(is_array($res['sources'] ?? null) ? $res['sources'] : [], 0, 3);
        if ([] !== $sources) {
            $lines[] = '';
            $lines[] = '📚 Sources :';
            foreach ($sources as $i => $s) {
                $date = isset($s['published_at']) && is_string($s['published_at']) ? ' ('.mb_substr($s['published_at'], 0, 10).')' : '';
                $lines[] = sprintf('%d. %s%s %s', $i + 1, $s['title'] ?? 'Article', $date, $s['url'] ?? '');
            }
        }
        $context = is_array($res['context'] ?? null) ? $res['context'] : [];
        foreach (array_slice($context['notices'] ?? [], 0, 1) as $notice) {
            $lines[] = '';
            $lines[] = '⚠️ '.($notice['text'] ?? '');
        }
        $lines[] = '';
        $lines[] = 'Synthèse de presse, pas un verdict. Écrivez AIDE pour les alertes.';

        return implode("\n", $lines);
    }

    private function subscribe(InboundMessage $msg, string $spec): void
    {
        $existing = $this->rules->byTarget('whatsapp', $msg->chatId);
        if (count($existing) >= self::MAX_RULES_PER_CHAT) {
            $this->reply($msg, sprintf('Vous avez déjà %d alertes. Écrivez STOP pour tout arrêter, puis recommencez.', count($existing)));

            return;
        }
        [$provinces, $themes, $keywords] = self::parseSpec($spec);
        try {
            $rule = WatchRule::create(mb_substr($spec, 0, 60), $provinces, $themes, $keywords, 'whatsapp', $msg->chatId);
        } catch (\InvalidArgumentException) {
            $this->reply($msg, "Je n'ai pas compris. Exemple : SUIVRE Goma sécurité, ou SUIVRE Kinshasa élections.");

            return;
        }
        $this->rules->save($rule);
        $this->reply($msg, sprintf(
            "✅ Alerte créée : %s.\nVous recevrez les nouveaux articles correspondants (6 au plus par heure). Écrivez STOP pour arrêter.",
            $rule->describe(),
        ));
    }

    /**
     * « Goma sécurité ebola » → provinces [NK], thèmes [securite], mots-clés [ebola].
     *
     * @return array{0: list<string>, 1: list<string>, 2: list<string>}
     */
    public static function parseSpec(string $spec): array
    {
        $words = preg_split('/[\s,;]+/u', trim($spec)) ?: [];
        $provinces = [];
        $themes = [];
        $keywords = [];
        for ($i = 0, $n = count($words); $i < $n; ++$i) {
            $w = $words[$i];
            // Noms composés : « Nord Kivu », « Haut Katanga », « Mbuji Mayi ».
            if ($i + 1 < $n && null !== ($p = RdcCatalog::findProvince($w.' '.$words[$i + 1]))) {
                $provinces[] = $p;
                ++$i;
                continue;
            }
            if (null !== ($p = RdcCatalog::findProvince($w))) {
                $provinces[] = $p;
            } elseif (null !== ($t = RdcCatalog::findTheme($w))) {
                $themes[] = $t;
            } elseif (mb_strlen($w) >= 3 && !in_array(RdcCatalog::fold($w), ['les', 'des', 'sur', 'pour', 'dans', 'na', 'ya', 'kwa', 'the'], true)) {
                $keywords[] = $w;
            }
        }

        return [array_values(array_unique($provinces)), array_values(array_unique($themes)), array_slice($keywords, 0, 5)];
    }

    private function unsubscribe(InboundMessage $msg): void
    {
        $rules = $this->rules->byTarget('whatsapp', $msg->chatId);
        foreach ($rules as $rule) {
            $rule->deactivate();
            $this->rules->save($rule);
        }
        $this->reply($msg, [] === $rules ? "Vous n'aviez aucune alerte active." : sprintf('🛑 %d alerte(s) arrêtée(s). Écrivez SUIVRE … pour en créer une nouvelle.', count($rules)));
    }

    private function listRules(InboundMessage $msg): void
    {
        $rules = $this->rules->byTarget('whatsapp', $msg->chatId);
        if ([] === $rules) {
            $this->reply($msg, "Aucune alerte active. Exemple : SUIVRE Bukavu santé");

            return;
        }
        $lines = ['🔔 Vos alertes :'];
        foreach ($rules as $r) {
            $lines[] = '• '.$r->describe();
        }
        $lines[] = 'STOP pour tout arrêter.';
        $this->reply($msg, implode("\n", $lines));
    }

    private function sendDigest(InboundMessage $msg, string $spec): void
    {
        [$provinces, $themes] = self::parseSpec($spec);
        $d = $this->digest->build(7, $provinces[0] ?? null, $themes[0] ?? null, false);
        $this->reply($msg, $this->digest->toText($d));
    }

    private function reply(InboundMessage $msg, string $text): void
    {
        $this->whapi->sendText($msg->chatId, $text);
    }

    public static function help(): string
    {
        return implode("\n", [
            '👋 RDC News Intelligence — veille et vérification de l’actualité.',
            '',
            '• Posez une question (texte ou vocal) : « Est-ce vrai que… ? »',
            '• SUIVRE Goma sécurité → alertes sur une province, un thème ou un mot',
            '• RÉSUMÉ Kinshasa → note des 7 derniers jours',
            '• MES ALERTES · STOP',
            '',
            'Kiswahili : FUATILIA Bukavu afya · MUHTASARI Goma · ACHA',
            'Lingala : LANDA Kinshasa maponami · TIKA',
            '',
            'Les réponses résument des articles datés et citent leurs sources ; elles ne remplacent pas les communiqués officiels.',
        ]);
    }
}
