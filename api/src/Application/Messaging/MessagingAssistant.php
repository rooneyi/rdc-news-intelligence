<?php

declare(strict_types=1);

namespace App\Application\Messaging;

use App\Application\Veille\DigestBuilder;
use App\Application\Veille\VeilleNotes;
use App\Domain\Check\Channel;
use App\Domain\Check\CheckRequest;
use App\Domain\Check\CheckStore;
use App\Domain\Port\MlClientInterface;
use App\Domain\Rdc\RdcCatalog;
use App\Domain\Veille\WatchRule;
use App\Domain\Veille\WatchRuleRepository;
use App\Infrastructure\Messaging\InboundMessage;
use Psr\Cache\CacheItemPoolInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\RateLimiter\RateLimiterFactory;

/**
 * Assistant WhatsApp et Telegram, en privé comme dans les groupes : vérification d'un message écrit,
 * vocal ou en image (capture d'écran, faux communiqué), alertes et note de veille.
 *
 * Dans un groupe, pour faire vérifier une rumeur : répondre au message suspect en mentionnant le bot
 * (« @bot c'est vrai ? »), ou écrire /verifier en réponse. Le bot peut aussi réagir seul aux messages
 * transférés qui parlent de la RDC (option MESSAGING_GROUP_AUTO_CHECK).
 *
 * Commandes (FR / kiswahili / lingala) :
 *   AIDE · MSAADA · LISALISI            → mode d'emploi
 *   SUIVRE Goma sécurité · FUATILIA …   → alerte (province, thème ou mot-clé)
 *   MES ALERTES                         → liste
 *   STOP · ACHA · TIKA                  → arrêter toutes ses alertes
 *   RÉSUMÉ Nord-Kivu · MUHTASARI …      → note des 7 derniers jours
 * Tout autre message est traité comme une information à vérifier dans les articles collectés.
 */
final class MessagingAssistant
{
    private const MAX_RULES_PER_CHAT = 5;

    /** En dessous, le texte lu sur une image est jugé inexploitable (photo sans texte). */
    public const MIN_OCR_LETTERS = 25;

    public function __construct(
        private readonly Gateways $gateways,
        private readonly MlClientInterface $ml,
        private readonly ClaimCoverage $coverage,
        private readonly WatchRuleRepository $rules,
        private readonly DigestBuilder $digest,
        private readonly VeilleNotes $notes,
        private readonly CheckStore $checks,
        private readonly LoggerInterface $logger,
        private readonly CacheItemPoolInterface $cache,
        #[Autowire(service: 'limiter.whatsapp')]
        private readonly RateLimiterFactory $limiter,
        #[Autowire(service: 'limiter.messaging_group_auto')]
        private readonly RateLimiterFactory $autoLimiter,
        #[Autowire('%env(bool:default:messaging_group_auto_check:MESSAGING_GROUP_AUTO_CHECK)%')]
        private readonly bool $autoCheckForwarded = true,
        /** Ajoute un résumé rédigé par le modèle de langage (lent sur un serveur sans GPU : plusieurs minutes). */
        #[Autowire('%env(bool:default:messaging_llm_summary:MESSAGING_LLM_SUMMARY)%')]
        private readonly bool $llmSummary = false,
        #[Autowire('%env(default:frontend_default_url:FRONTEND_BASE_URL)%')]
        private readonly string $siteUrl = '',
    ) {
    }

    /** Langue de la réponse en cours (fr, en, sw). */
    private string $lang = 'fr';

    public function handle(InboundMessage $msg): void
    {
        $this->lang = self::commandLang((string) $msg->text) ?? 'fr';
        $gw = $this->gateways->for($msg->channel);
        $ownText = trim($gw->stripMention((string) $msg->text));

        $reason = GroupPolicy::decide($msg, $ownText, $this->autoCheckForwarded);
        if (null === $reason) {
            return;
        }
        $auto = GroupPolicy::FORWARDED === $reason;
        $limiter = $auto ? $this->autoLimiter : $this->limiter;
        if (!$limiter->create(hash('sha256', $msg->channel.$msg->chatId))->consume(1)->isAccepted()) {
            if (!$auto) {
                $this->reply($msg, Phrases::t($this->lang, 'too_many'));
            }

            return;
        }

        // « 1 » / « 2 » juste après une réponse : retour utile / pas utile (conversation privée).
        if (!$msg->isGroup && !$auto && $this->recordFeedback($msg, $ownText)) {
            return;
        }

        // Commandes : sur le texte de la personne, pas sur le message cité.
        $command = GroupPolicy::command($ownText);
        $plain = null !== $command ? trim((string) preg_replace('/^\s*[\/!#]\p{L}+(@\S+)?/u', '', $ownText)) : $ownText;
        if (!$auto && $this->handleCommand($msg, null !== $command ? $command.' '.$plain : $ownText)) {
            return;
        }

        // « @bot vrai ? » ou « /verifier » en réponse à un message : on vérifie le message cité.
        $checkQuoted = $msg->hasQuote() && !$auto && (in_array($command, ['verifier', 'verif', 'check', 'vrai', 'faux', 'thibitisha', 'kweli', 'solo'], true)
            || self::isShortAsk($plain) || $msg->mentionsBot);
        if ($checkQuoted) {
            $this->checkContent($msg, $msg->quotedKind ?? 'text', $msg->quotedText, $msg->quotedMediaRef, $msg->quotedId, false);

            return;
        }
        if ($msg->isGroup && '' === $plain && 'text' === $msg->kind) {
            $this->reply($msg, Phrases::t($this->lang, 'group_hint'), $msg->messageId);

            return;
        }

        // Suite de conversation : « et à Bukavu ? » complète le sujet précédent de ce chat.
        if ('text' === $msg->kind && !$auto && null !== ($topic = $this->followUpTopic($msg, $plain))) {
            $plain = $topic.' — '.$plain;
        }

        $this->checkContent($msg, $msg->kind, '' === $plain ? null : $plain, $msg->mediaRef, $msg->messageId, $auto);
    }

    /** Sujet précédent de ce chat si le message ressemble à une suite (« et à Goma ? », « na Bukavu? », « and Beni? »). */
    private function followUpTopic(InboundMessage $msg, string $text): ?string
    {
        $t = trim($text);
        if ('' === $t || mb_strlen($t) > 60 || !preg_match('/^(et|mais|alors|and|what about|na|pia|sasa|je|bongo|kasi)\b|^(à|a|au|en|in)\s+\p{Lu}/iu', $t)) {
            return null;
        }
        $item = $this->cache->getItem('chat_topic_'.hash('sha256', $msg->channel.$msg->chatId));

        return $item->isHit() ? (string) $item->get() : null;
    }

    private static function feedbackKey(InboundMessage $msg): string
    {
        return 'last_check_'.hash('sha256', $msg->channel.$msg->chatId);
    }

    /** @return bool vrai si le message était un retour (1, 2, 👍, 👎) sur la dernière réponse */
    private function recordFeedback(InboundMessage $msg, string $text): bool
    {
        $t = trim($text);
        $yes = in_array($t, ['1', '👍', '1.', 'oui utile'], true);
        $no = in_array($t, ['2', '👎', '2.'], true);
        if (!$yes && !$no) {
            return false;
        }
        $item = $this->cache->getItem(self::feedbackKey($msg));
        if (!$item->isHit()) {
            return false;
        }
        try {
            $this->checks->feedback((int) $item->get(), $yes);
        } catch (\Throwable) {
        }
        $this->cache->deleteItem(self::feedbackKey($msg));
        $this->reply($msg, Phrases::t($this->lang, $yes ? 'feedback_yes' : 'feedback_no'));

        return true;
    }

    private function rememberTopic(InboundMessage $msg, string $claim): void
    {
        $item = $this->cache->getItem('chat_topic_'.hash('sha256', $msg->channel.$msg->chatId));
        $item->set(mb_substr(explode(' — ', $claim)[0], 0, 300));
        $item->expiresAfter(900);
        $this->cache->save($item);
    }

    /** Langue d'une commande connue (AIDE, MSAADA, HELP…), sinon null. */
    public static function commandLang(string $text): ?string
    {
        $first = RdcCatalog::fold(strtok(trim($text), " \n") ?: '');

        return match (true) {
            in_array(ltrim($first, '/!#'), ['msaada', 'fuatilia', 'muhtasari', 'acha', 'thibitisha', 'kweli', 'jambo', 'habari'], true) => 'sw',
            in_array(ltrim($first, '/!#'), ['help', 'follow', 'summary', 'check', 'hello', 'hi'], true) => 'en',
            default => null,
        };
    }

    /** Langue du message, détectée par le service ML (fr, en, sw ; lingala & co → français). */
    private function detectLang(string $text): string
    {
        if (preg_match_all('/\p{L}+/u', $text) < 3) {
            return $this->lang;
        }
        $ctx = $this->ml->enrich($text, '', true);

        return Phrases::lang(isset($ctx['lang']) ? (string) $ctx['lang'] : null);
    }

    /**
     * Obtient le texte à vérifier (écrit, vocal transcrit ou lu sur l'image), puis répond.
     * En mode spontané ($auto), tout échec ou hors-sujet se termine en silence.
     */
    private function checkContent(InboundMessage $msg, string $kind, ?string $text, ?string $mediaRef, ?string $replyTo, bool $auto): void
    {
        $replyTo = $msg->isGroup ? $replyTo : null;
        $claim = trim((string) $text);
        $prefix = '';
        if (!$auto) {
            // Retour immédiat « en train d'écrire… » : la personne sait que sa demande est prise.
            $this->gateways->for($msg->channel)->typing($msg->chatId);
        }

        if ('voice' === $kind) {
            $heard = $this->transcribe($msg, $mediaRef, $replyTo, $auto);
            if (null === $heard) {
                return;
            }
            $claim = $heard;
            $prefixKey = ['heard', mb_substr($heard, 0, 400)];
        } elseif ('image' === $kind) {
            $read = null === $mediaRef ? '' : $this->readImage($msg, $mediaRef);
            if (self::letters($read) < self::MIN_OCR_LETTERS && self::letters($claim) < self::MIN_OCR_LETTERS) {
                if (!$auto) {
                    $this->reply($msg, Phrases::t($this->lang, 'photo_no_text'), $replyTo);
                }

                return;
            }
            if (self::letters($read) >= self::MIN_OCR_LETTERS) {
                $claim = trim($claim."\n".$read);
                $prefixKey = ['read_image', mb_substr(self::oneLine($read), 0, 300)];
            }
        } elseif (!in_array($kind, ['text'], true)) {
            if (!$auto) {
                $this->reply($msg, Phrases::t($this->lang, 'help'), $replyTo);
            }

            return;
        }

        if ('' === $claim) {
            if (!$auto) {
                $this->reply($msg, Phrases::t($this->lang, 'help'), $replyTo);
            }

            return;
        }
        if ($auto && !GroupPolicy::looksLikeRdcClaim($claim)) {
            return;
        }

        $this->lang = $this->detectLang($claim);
        if (isset($prefixKey)) {
            $prefix = Phrases::t($this->lang, $prefixKey[0], $prefixKey[1])."\n\n";
        }

        $this->answer($msg, $claim, $prefix.($auto ? Phrases::t($this->lang, 'forwarded')."\n\n" : ''), $replyTo, $auto);
    }

    private function transcribe(InboundMessage $msg, ?string $mediaRef, ?string $replyTo, bool $auto): ?string
    {
        $audio = null === $mediaRef ? null : $this->gateways->for($msg->channel)->fetchMedia($mediaRef);
        if (null === $audio) {
            if (!$auto) {
                $this->reply($msg, Phrases::t($this->lang, 'voice_download'), $replyTo);
            }

            return null;
        }
        $ext = str_contains((string) $msg->mediaMime, 'mpeg') ? '.mp3' : (str_contains((string) $msg->mediaMime, 'mp4') ? '.m4a' : '.ogg');
        $t = $this->ml->transcribe($audio, 'voice'.$ext);
        $text = trim((string) ($t['text'] ?? ''));
        if (isset($t['error']) || '' === $text) {
            $this->logger->warning('[Messagerie] transcription impossible', ['error' => $t['error'] ?? 'vide']);
            if (!$auto) {
                $this->reply($msg, Phrases::t($this->lang, 'voice_failed'), $replyTo);
            }

            return null;
        }

        return $text;
    }

    private function readImage(InboundMessage $msg, string $mediaRef): string
    {
        // Le message cité vient du même chat : même canal pour le télécharger.
        $bytes = $this->gateways->for($msg->channel)->fetchMedia($mediaRef);
        if (null === $bytes) {
            return '';
        }
        $res = $this->ml->ocr($bytes);
        if (isset($res['error'])) {
            $this->logger->warning('[Messagerie] lecture d’image impossible', ['error' => $res['error']]);

            return '';
        }

        return self::cleanOcr((string) ($res['text'] ?? ''));
    }

    private function answer(InboundMessage $msg, string $claim, string $prefix, ?string $replyTo, bool $auto): void
    {
        $check = null;
        try {
            $check = $this->checks->save(CheckRequest::create(mb_substr($claim, 0, 2000), 'telegram' === $msg->channel ? Channel::Telegram : Channel::Whatsapp));
        } catch (\Throwable) {
        }

        $report = $this->coverage->forClaim($claim);
        if (null !== $check && null !== $check->id()) {
            try {
                // Radar des rumeurs : empreinte de la conversation (jamais le numéro), langue, couverture.
                $level = [] === $report['matches'] ? 'aucun_article' : (string) ($report['confidence']['level'] ?? 'trouve');
                $this->checks->annotate($check->id(), hash('sha256', $msg->channel.'|'.$msg->chatId), $this->lang, $report['searched'] ? $level : null);
            } catch (\Throwable) {
            }
        }
        // Spontanément, on ne répond que si des articles sont trouvés : pas de bruit dans le groupe.
        if ($auto && [] === $report['matches']) {
            return;
        }
        if (!$report['searched'] && $auto) {
            return;
        }
        $this->rememberTopic($msg, $claim);
        // La synthèse déjà rédigée est en français : pour une autre langue, le modèle la réécrit ensuite.
        if ('fr' !== $this->lang) {
            $report['storySummary'] = null;
        }
        $names = $this->coverage->sourceNames();
        // 1) Réponse immédiate (quelques dizaines de millisecondes) : niveau, médias, date, liens.
        $text = $prefix.CoverageReport::format($report, $names, null, $this->lang, 'whatsapp' === $msg->channel, $this->siteUrl);
        if (!$msg->isGroup && !$auto && $report['searched'] && null !== $check && null !== $check->id()) {
            $text .= "\n\n".Phrases::t($this->lang, 'feedback_ask');
            $item = $this->cache->getItem(self::feedbackKey($msg));
            $item->set($check->id());
            $item->expiresAfter(1800);
            $this->cache->save($item);
        }
        $this->reply($msg, $text, $replyTo);
        // 2) Puis, si le modèle est en ligne, un résumé court en second message (jamais pour un transfert spontané).
        if (!$auto && null === ($report['storySummary'] ?? null)) {
            $brief = $this->summary($report, $names, $msg);
            if ('' !== $brief) {
                $this->reply($msg, $brief, $replyTo);
            }
        }
    }

    /**
     * Résumé court rédigé par le modèle (GPU) à partir des articles trouvés, dans la langue de la personne.
     * Modèle éteint ou lent : rien n'est envoyé, la première réponse suffit.
     *
     * @param array{matches: list<array{article: \App\Domain\Article\Article, similarity: float}>} $report
     * @param array<string, string>                                                                 $names
     */
    private function summary(array $report, array $names, InboundMessage $msg): string
    {
        if (!$this->llmSummary || [] === $report['matches']) {
            return '';
        }
        $items = [];
        $seen = [];
        foreach ($report['matches'] as $m) {
            $a = $m['article'];
            $src = (string) $a->sourceId();
            if (isset($seen[$src]) || count($items) >= 4) {
                continue;
            }
            $seen[$src] = true;
            $items[] = [
                'title' => mb_substr($a->title(), 0, 300),
                'source' => $names[$src] ?? $src,
                'date' => $a->publishedAtDate()->format('Y-m-d'),
                'text' => mb_substr($a->content(), 0, 1500),
            ];
        }
        $this->gateways->for($msg->channel)->typing($msg->chatId);
        $res = $this->ml->summarize('story', $items, $this->lang);
        $text = trim((string) ($res['text'] ?? ''));
        if (isset($res['error']) || '' === $text) {
            return '';
        }
        if (mb_strlen($text) > 900) {
            $text = rtrim(mb_substr($text, 0, 900)).'…';
        }
        $head = Phrases::t($this->lang, 'in_brief');

        return '📝 '.('whatsapp' === $msg->channel ? '*'.$head.'*' : $head)."\n".$text;
    }

    /** @return bool vrai si le texte était une commande traitée */
    private function handleCommand(InboundMessage $msg, string $text): bool
    {
        $folded = RdcCatalog::fold($text);
        $first = strtok($folded, '-') ?: '';
        $rest = trim(mb_substr($text, mb_strlen(strtok($text, ' ') ?: '')));
        $replyTo = $msg->isGroup ? $msg->messageId : null;

        if (in_array($folded, ['aide', 'help', 'start', 'menu', 'msaada', 'lisalisi', 'salisa', '?', 'bonjour', 'jambo', 'mbote', 'moyo'], true)) {
            $this->reply($msg, Phrases::t($this->lang, 'help'), $replyTo);

            return true;
        }
        if (in_array($first, ['note', 'notes', 'quotidien', 'daily', 'kila-siku'], true)) {
            $this->subscribeNote($msg, $rest);

            return true;
        }
        if (in_array($folded, ['stop', 'arret', 'arreter', 'acha', 'tika', 'desabonner'], true)) {
            $this->unsubscribe($msg);

            return true;
        }
        if (in_array($folded, ['mes-alertes', 'alertes', 'liste', 'my-alerts', 'alerts', 'arifa-zangu', 'arifa'], true)) {
            $this->listRules($msg);

            return true;
        }
        if (in_array($first, ['suivre', 'fuatilia', 'landa', 'abonner', 'follow'], true) && '' !== $rest) {
            $this->subscribe($msg, $rest);

            return true;
        }
        if (in_array($first, ['resume', 'muhtasari', 'bokuse', 'summary'], true)) {
            $this->sendDigest($msg, $rest);

            return true;
        }

        return false;
    }

    /** « vrai ? », « c'est vrai ? », « ni kweli ? », « ezali solo ? », ou rien du tout. */
    public static function isShortAsk(string $text): bool
    {
        $t = trim($text);

        return '' === $t || (mb_strlen($t) <= 40 && (bool) preg_match('/\?|vrai|faux|v[ée]rif|kweli|solo|true|fake|confirm/iu', $t));
    }

    public static function cleanOcr(string $text): string
    {
        $lines = array_filter(array_map('trim', preg_split('/\R/u', $text) ?: []), static fn ($l) => self::letters($l) >= 2);

        return mb_substr(trim(implode("\n", $lines)), 0, 1500);
    }

    public static function letters(string $s): int
    {
        return (int) preg_match_all('/\p{L}/u', $s);
    }

    private static function oneLine(string $s): string
    {
        return trim((string) preg_replace('/\s+/u', ' ', $s));
    }

    public static function photoWithoutText(): string
    {
        return "🖼️ Je ne lis pas de texte sur cette image. Je peux vérifier les captures d’écran, communiqués et articles, "
            ."mais pas l’origine d’une photo seule (elle peut être ancienne ou venir d’ailleurs). "
            ."Écrivez ce que la photo est censée montrer (lieu, date, événement) et je cherche ce qu’en disent les médias.";
    }

    /** @param array<string, mixed> $res */
    public static function formatAnswer(array $res): string
    {
        $summary = trim((string) ($res['summary'] ?? ''));
        if (mb_strlen($summary) > 1300) {
            $summary = rtrim(mb_substr($summary, 0, 1300)).'…';
        }
        $lines = ['' !== $summary ? $summary : "Je n'ai trouvé aucun article des médias suivis sur ce sujet. Prudence : une information que personne ne rapporte mérite d'être recoupée avant d'être partagée."];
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
        $existing = $this->rules->byTarget($msg->channel, $msg->chatId);
        if (count($existing) >= self::MAX_RULES_PER_CHAT) {
            $this->reply($msg, sprintf('Vous avez déjà %d alertes. Écrivez STOP pour tout arrêter, puis recommencez.', count($existing)));

            return;
        }
        [$provinces, $themes, $keywords] = self::parseSpec($spec);
        try {
            $rule = WatchRule::create(mb_substr($spec, 0, 60), $provinces, $themes, $keywords, $msg->channel, $msg->chatId);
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

    private function subscribeNote(InboundMessage $msg, string $spec): void
    {
        [$provinces] = self::parseSpec($spec);
        $folded = RdcCatalog::fold($spec);
        $scope = $provinces[0] ?? (in_array($folded, ['', 'rdc', 'drc', 'national', 'congo', 'pays'], true) ? VeilleNotes::NATIONAL : null);
        if (null === $scope) {
            $this->reply($msg, "Je n'ai pas reconnu la province. Exemple : NOTE Nord-Kivu, NOTE Kinshasa, ou NOTE RDC pour la note nationale.");

            return;
        }
        $this->notes->subscribe($msg->channel, $msg->chatId, $scope, $this->lang);
        $this->reply($msg, sprintf('✅ Vous recevrez chaque matin la note de veille « %s », rédigée à partir des articles des 3 derniers jours. STOP pour arrêter.', VeilleNotes::scopeName($scope)));
        $note = $this->notes->latest($scope);
        if (null !== $note) {
            $this->reply($msg, $this->notes->toMessage($note));
        }
    }

    private function unsubscribe(InboundMessage $msg): void
    {
        $this->notes->unsubscribeAll($msg->channel, $msg->chatId);
        $rules = $this->rules->byTarget($msg->channel, $msg->chatId);
        foreach ($rules as $rule) {
            $rule->deactivate();
            $this->rules->save($rule);
        }
        $this->reply($msg, [] === $rules ? "Vous n'aviez aucune alerte active." : sprintf('🛑 %d alerte(s) arrêtée(s). Écrivez SUIVRE … pour en créer une nouvelle.', count($rules)));
    }

    private function listRules(InboundMessage $msg): void
    {
        $rules = $this->rules->byTarget($msg->channel, $msg->chatId);
        if ([] === $rules) {
            $this->reply($msg, 'Aucune alerte active. Exemple : SUIVRE Bukavu santé');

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
        // Note rédigée du jour si elle existe pour cette province (ou la note nationale).
        if ([] === $themes) {
            $note = $this->notes->latest($provinces[0] ?? VeilleNotes::NATIONAL);
            if (null !== $note && new \DateTimeImmutable($note['createdAt']) > new \DateTimeImmutable('-36 hours')) {
                $this->reply($msg, $this->notes->toMessage($note));

                return;
            }
        }
        $d = $this->digest->build(7, $provinces[0] ?? null, $themes[0] ?? null, false);
        $this->reply($msg, $this->digest->toText($d));
    }

    private function reply(InboundMessage $msg, string $text, ?string $replyTo = null): void
    {
        $this->gateways->for($msg->channel)->sendText($msg->chatId, $text, $replyTo);
    }

    public static function help(string $lang = 'fr'): string
    {
        return Phrases::t($lang, 'help');
    }
}
