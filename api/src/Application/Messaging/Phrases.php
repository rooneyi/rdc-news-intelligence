<?php

declare(strict_types=1);

namespace App\Application\Messaging;

/**
 * Phrases du bot en français, anglais et kiswahili. Pour le lingala, le tshiluba et le kikongo,
 * le bot répond en français (traductions non validées) : la synthèse du modèle suit la même règle.
 */
final class Phrases
{
    public const LANGS = ['fr', 'en', 'sw'];

    private const T = [
        'nothing' => [
            'fr' => '🔎 Aucun des %d médias suivis n’a publié cette information.',
            'en' => '🔎 None of the %d media we follow has published this information.',
            'sw' => '🔎 Hakuna kati ya vyombo %d vya habari tunavyofuatilia kilichochapisha habari hii.',
        ],
        // Verdict en tête de réponse : une décision rapide (partager ou non), déduite des médias suivis.
        'v_faux' => ['fr' => 'FAUX', 'en' => 'FALSE', 'sw' => 'UONGO'],
        'v_dementi' => ['fr' => 'DÉMENTI', 'en' => 'DENIED', 'sw' => 'IMEKANUSHWA'],
        'v_vrai' => ['fr' => 'VRAI', 'en' => 'TRUE', 'sw' => 'KWELI'],
        'v_verifie' => ['fr' => 'DÉJÀ VÉRIFIÉ', 'en' => 'ALREADY CHECKED', 'sw' => 'IMESHAHAKIKIWA'],
        'v_probable' => ['fr' => 'PROBABLEMENT VRAI', 'en' => 'PROBABLY TRUE', 'sw' => 'HUENDA NI KWELI'],
        'v_a_confirmer' => ['fr' => 'PROBABLE, À CONFIRMER', 'en' => 'LIKELY, TO BE CONFIRMED', 'sw' => 'INAWEZEKANA, ITHIBITISHWE'],
        'v_ancien' => ['fr' => 'INFO ANCIENNE', 'en' => 'OLD NEWS', 'sw' => 'HABARI YA ZAMANI'],
        'v_non_confirme' => ['fr' => 'NON CONFIRMÉ', 'en' => 'NOT CONFIRMED', 'sw' => 'HAIJATHIBITISHWA'],
        'why_faux' => ['fr' => '%s a vérifié : c’est faux.', 'en' => '%s checked it: it is false.', 'sw' => '%s imehakiki: si kweli.'],
        'why_vrai' => ['fr' => '%s a vérifié : c’est vrai.', 'en' => '%s checked it: it is true.', 'sw' => '%s imehakiki: ni kweli.'],
        'why_verifie' => ['fr' => '%s a déjà vérifié cette information.', 'en' => '%s has already checked this information.', 'sw' => '%s tayari imehakiki habari hii.'],
        'why_dementi' => ['fr' => 'Les médias rapportent un démenti (%s).', 'en' => 'The media report a denial (%s).', 'sw' => 'Vyombo vya habari vinaripoti kukanushwa (%s).'],
        'why_probable' => ['fr' => '%d médias en parlent, dont des médias fiables', 'en' => '%d media report it, including reliable ones', 'sw' => 'Vyombo %d vinaripoti, vikiwemo vya kuaminika'],
        'why_a_confirmer' => ['fr' => '%d médias en parlent, aucun encore jugé fiable', 'en' => '%d media report it, none yet rated reliable', 'sw' => 'Vyombo %d vinaripoti, hakuna kilichoaminika bado'],
        'why_a_confirmer_one' => ['fr' => '%d médias en parlent, dont un seul jugé fiable', 'en' => '%d media report it, only one rated reliable', 'sw' => 'Vyombo %d vinaripoti, kimoja tu cha kuaminika'],
        'why_single_strong' => ['fr' => 'Un seul média en parle, jugé fiable : %s.', 'en' => 'Only one outlet reports it, rated reliable: %s.', 'sw' => 'Chombo kimoja tu kinaripoti, cha kuaminika: %s.'],
        'why_ancien' => ['fr' => 'Rapportée le %s par %d média(s). Elle circule peut-être comme si elle était nouvelle.', 'en' => 'Reported on %s by %d outlet(s). It may be circulating as if it were new.', 'sw' => 'Iliripotiwa tarehe %s na vyombo %d. Huenda inasambazwa kana kwamba ni mpya.'],
        'why_nothing' => ['fr' => 'Aucun des %d médias suivis n’en parle.', 'en' => 'None of the %d media we follow reports it.', 'sw' => 'Hakuna kati ya vyombo %d tunavyofuatilia kinachoripoti.'],
        'why_single' => ['fr' => 'Un seul média en parle : %s.', 'en' => 'Only one outlet reports it: %s.', 'sw' => 'Chombo kimoja tu kinaripoti: %s.'],
        'do_faux' => ['fr' => 'Ne partagez pas.', 'en' => 'Do not share.', 'sw' => 'Usisambaze.'],
        'do_dementi' => ['fr' => 'Ne partagez pas comme un fait.', 'en' => 'Do not share it as a fact.', 'sw' => 'Usisambaze kama ukweli.'],
        'do_vrai' => ['fr' => 'Vous pouvez partager, en citant la vérification.', 'en' => 'You can share it, citing the fact-check.', 'sw' => 'Unaweza kusambaza, ukitaja uhakiki.'],
        'do_verifie' => ['fr' => 'Lisez la vérification avant de partager.', 'en' => 'Read the fact-check before sharing.', 'sw' => 'Soma uhakiki kabla ya kusambaza.'],
        'do_probable' => ['fr' => 'Vous pouvez partager, en citant la source.', 'en' => 'You can share it, citing the source.', 'sw' => 'Unaweza kusambaza, ukitaja chanzo.'],
        'do_a_confirmer' => ['fr' => 'Attendez une deuxième source fiable avant de partager.', 'en' => 'Wait for a second reliable source before sharing.', 'sw' => 'Subiri chanzo cha pili cha kuaminika kabla ya kusambaza.'],
        'do_ancien' => ['fr' => 'Ne la partagez pas comme une nouvelle.', 'en' => 'Do not share it as news.', 'sw' => 'Usiisambaze kama habari mpya.'],
        'do_non_confirme' => ['fr' => 'Ne partagez pas pour l’instant.', 'en' => 'Do not share it for now.', 'sw' => 'Usisambaze kwa sasa.'],
        'not_proof' => ['fr' => 'Ça ne prouve pas que c’est faux : rien ne le confirme encore.', 'en' => 'That does not prove it is false: nothing confirms it yet.', 'sw' => 'Hii haithibitishi kuwa ni uongo: hakuna kinachothibitisha bado.'],
        'nothing_title' => ['fr' => 'Aucun média suivi n’en parle', 'en' => 'None of the media we follow reports this', 'sw' => 'Hakuna chombo cha habari tunachofuatilia kinachoripoti hili'],
        'nothing_count' => ['fr' => '(%d médias vérifiés)', 'en' => '(%d media checked)', 'sw' => '(vyombo %d vimekaguliwa)'],
        // « Confirmé » se lisait comme « c'est vrai » alors que les articles peuvent démentir : on dit qui en parle.
        'short_confirme' => ['fr' => 'Plusieurs médias fiables en parlent', 'en' => 'Several reliable media cover this', 'sw' => 'Vyombo kadhaa vya kuaminika vinaripoti hili'],
        'short_recoupe' => ['fr' => 'Plusieurs médias en parlent', 'en' => 'Several media cover this', 'sw' => 'Vyombo kadhaa vinaripoti hili'],
        'short_source_unique' => ['fr' => 'Un seul média en parle', 'en' => 'Only one outlet reports it', 'sw' => 'Chombo kimoja tu kinaripoti'],
        'short_a_verifier' => ['fr' => 'À vérifier : un seul média, peu fiable', 'en' => 'To be checked: one outlet, low reliability', 'sw' => 'Ihakikishwe: chombo kimoja, uaminifu mdogo'],
        'short_proche' => ['fr' => 'Sujet proche, fait exact non confirmé', 'en' => 'Related topic, exact fact not confirmed', 'sw' => 'Mada inayohusiana, tukio halisi halijathibitishwa'],
        'proche_hint' => ['fr' => 'Des articles parlent de ce sujet, mais aucun ne rapporte exactement ce message. Prudence avant de partager.', 'en' => 'Some articles cover this topic, but none reports exactly this message. Be careful before sharing.', 'sw' => 'Makala kadhaa zinazungumzia mada hii, lakini hakuna inayoripoti ujumbe huu hasa. Kuwa mwangalifu kabla ya kusambaza.'],
        'read_close' => ['fr' => 'Articles proches', 'en' => 'Related articles', 'sw' => 'Makala zinazohusiana'],
        'feedback_ask' => ['fr' => 'Cette réponse vous aide ? Répondez 1 (oui) ou 2 (non).', 'en' => 'Was this helpful? Reply 1 (yes) or 2 (no).', 'sw' => 'Jibu hili limekusaidia? Jibu 1 (ndiyo) au 2 (hapana).'],
        'feedback_yes' => ['fr' => 'Merci ! 🙏', 'en' => 'Thank you! 🙏', 'sw' => 'Asante! 🙏'],
        'feedback_no' => ['fr' => 'Merci, c’est noté : vos retours servent à améliorer les réponses.', 'en' => 'Thanks, noted: your feedback helps us improve the answers.', 'sw' => 'Asante, tumepokea: maoni yako yanatusaidia kuboresha majibu.'],
        'factcheck' => ['fr' => 'Déjà vérifié par %s', 'en' => 'Already checked by %s', 'sw' => 'Tayari imehakikiwa na %s'],
        'nothing_other' => ['fr' => 'Aucun autre média suivi n’en parle', 'en' => 'No other media we follow reports this', 'sw' => 'Hakuna chombo kingine tunachofuatilia kinachoripoti hili'],
        'nothing_advice_checked' => ['fr' => 'Lisez la vérification ci-dessus avant de partager.', 'en' => 'Read the fact-check above before sharing.', 'sw' => 'Soma uhakiki ulio juu kabla ya kusambaza.'],
        'media_count' => ['fr' => '%d médias', 'en' => '%d media', 'sw' => 'Vyombo %d'],
        'media_one' => ['fr' => 'Seul média : %s. Attendez une deuxième source.', 'en' => 'Only outlet: %s. Wait for a second source.', 'sw' => 'Chombo pekee: %s. Subiri chanzo cha pili.'],
        'latest' => ['fr' => 'Article le plus récent : %s', 'en' => 'Latest article: %s', 'sw' => 'Makala ya karibuni: %s'],
        'today' => ['fr' => 'aujourd’hui', 'en' => 'today', 'sw' => 'leo'],
        'yesterday' => ['fr' => 'hier', 'en' => 'yesterday', 'sw' => 'jana'],
        'days_ago' => ['fr' => 'il y a %d jours', 'en' => '%d days ago', 'sw' => 'siku %d zilizopita'],
        'in_brief' => ['fr' => 'En bref (résumé IA des articles)', 'en' => 'In short (AI summary of the articles)', 'sw' => 'Kwa ufupi (muhtasari wa AI wa makala, kwa Kifaransa)'],
        'read' => ['fr' => 'À lire (ils peuvent confirmer ou démentir)', 'en' => 'Read (they may confirm or deny it)', 'sw' => 'Soma (zinaweza kuthibitisha au kukanusha)'],
        'details' => ['fr' => 'Tous les médias et le fil :', 'en' => 'All media and the timeline:', 'sw' => 'Vyombo vyote na mfululizo:'],
        'footer' => ['fr' => 'Verdict tiré des médias suivis, pas une décision officielle.', 'en' => 'Verdict drawn from the media we follow, not an official ruling.', 'sw' => 'Hukumu kutoka kwa vyombo tunavyofuatilia, si uamuzi rasmi.'],
        'nothing_advice' => [
            'fr' => 'Ça ne prouve pas que c’est faux. Avant de partager, attendez un média reconnu ou une source officielle.',
            'en' => 'That does not prove it is false. Before sharing, wait for a recognised outlet or an official source.',
            'sw' => 'Hii haithibitishi kuwa ni uongo. Kabla ya kusambaza, subiri chombo kinachotambulika au chanzo rasmi.',
        ],
        'not_verdict' => [
            'fr' => 'Synthèse de presse, pas un verdict.',
            'en' => 'Press summary, not a verdict.',
            'sw' => 'Muhtasari wa vyombo vya habari, si hukumu.',
        ],
        'not_verdict_long' => [
            'fr' => 'Synthèse de presse, pas un verdict : lisez les articles et vérifiez les dates. AIDE pour les alertes.',
            'en' => 'Press summary, not a verdict: read the articles and check the dates. Send HELP for alerts.',
            'sw' => 'Muhtasari wa habari, si hukumu: soma makala na uangalie tarehe. Tuma MSAADA kwa arifa.',
        ],
        'lvl_confirme' => ['en' => 'Confirmed by several reliable media — %d different media report this fact.', 'sw' => 'Imethibitishwa na vyombo kadhaa vya kuaminika — vyombo %d tofauti vinaripoti tukio hili.'],
        'lvl_recoupe' => ['en' => 'Corroborated — %d different media report this fact.', 'sw' => 'Imeripotiwa na vyombo kadhaa — vyombo %d tofauti vinaripoti tukio hili.'],
        'lvl_source_unique' => ['en' => 'Single source — only one media outlet reports this for now: wait for other sources.', 'sw' => 'Chanzo kimoja — chombo kimoja tu kinaripoti hili kwa sasa: subiri vyanzo vingine.'],
        'lvl_a_verifier' => ['en' => 'To be checked — a single outlet with low reliability reports this.', 'sw' => 'Ihakikishwe — chombo kimoja chenye uaminifu mdogo kinaripoti hili.'],
        'articles' => ['fr' => '📚 Articles :', 'en' => '📚 Articles:', 'sw' => '📚 Makala:'],
        'old' => [
            'fr' => 'Info ancienne : l’article le plus proche date du %s (%d jours). Elle circule peut-être comme si elle était nouvelle.',
            'en' => 'Old news: the closest article dates from %s (%d days). It may be circulating as if it were new.',
            'sw' => 'Habari ya zamani: makala iliyo karibu ni ya %s (siku %d). Huenda inasambazwa kana kwamba ni mpya.',
        ],
        'down' => [
            'fr' => 'Le service de recherche est momentanément indisponible. Réessayez dans quelques minutes.',
            'en' => 'The search service is temporarily unavailable. Please try again in a few minutes.',
            'sw' => 'Huduma ya utafutaji haipatikani kwa sasa. Tafadhali jaribu tena baada ya dakika chache.',
        ],
        'ai_summary' => ['fr' => '📝 Synthèse des articles (IA) :', 'en' => '📝 Summary of the articles (AI):', 'sw' => '📝 Muhtasari wa makala (AI):'],
        'heard' => ['fr' => '🎙️ J’ai compris : « %s »', 'en' => '🎙️ I understood: “%s”', 'sw' => '🎙️ Nimeelewa: « %s »'],
        'read_image' => ['fr' => '🖼️ Texte lu sur l’image : « %s »', 'en' => '🖼️ Text read in the image: “%s”', 'sw' => '🖼️ Maandishi yaliyosomwa kwenye picha: « %s »'],
        'forwarded' => [
            'fr' => '↪️ Message transféré — ce qu’en disent les médias :',
            'en' => '↪️ Forwarded message — what the media say:',
            'sw' => '↪️ Ujumbe uliotumwa — vyombo vya habari vinasema:',
        ],
        'photo_no_text' => [
            'fr' => '🖼️ Je ne lis pas de texte sur cette image. Je peux vérifier les captures d’écran, communiqués et articles, mais pas l’origine d’une photo seule (elle peut être ancienne ou venir d’ailleurs). Écrivez ce que la photo est censée montrer (lieu, date, événement) et je cherche ce qu’en disent les médias.',
            'en' => '🖼️ I cannot read any text in this image. I can check screenshots, statements and articles, but not where a photo alone comes from (it may be old or from elsewhere). Write what the photo is supposed to show (place, date, event) and I will look for what the media say.',
            'sw' => '🖼️ Siwezi kusoma maandishi kwenye picha hii. Ninaweza kukagua picha za skrini, taarifa na makala, lakini si asili ya picha peke yake (inaweza kuwa ya zamani au kutoka mahali pengine). Andika picha inadaiwa kuonyesha nini (mahali, tarehe, tukio) nami nitatafuta vyombo vya habari vinasema nini.',
        ],
        'voice_failed' => [
            'fr' => 'Je n’ai pas compris le message vocal. Pouvez-vous l’écrire, ou parler plus près du téléphone ?',
            'en' => 'I could not understand the voice message. Could you type it, or speak closer to the phone?',
            'sw' => 'Sikuelewa ujumbe wa sauti. Unaweza kuuandika, au kuongea karibu zaidi na simu?',
        ],
        'voice_download' => [
            'fr' => 'Le message vocal est trop long ou n’a pas pu être téléchargé. Essayez un vocal de moins de 2 minutes, ou écrivez votre question.',
            'en' => 'The voice message is too long or could not be downloaded. Try one under 2 minutes, or type your question.',
            'sw' => 'Ujumbe wa sauti ni mrefu sana au haukuweza kupakuliwa. Jaribu ujumbe wa chini ya dakika 2, au andika swali lako.',
        ],
        'too_many' => [
            'fr' => 'Vous avez envoyé beaucoup de messages. Réessayez dans quelques minutes, s’il vous plaît.',
            'en' => 'You have sent many messages. Please try again in a few minutes.',
            'sw' => 'Umetuma ujumbe mwingi. Tafadhali jaribu tena baada ya dakika chache.',
        ],
        'group_hint' => [
            'fr' => 'Répondez au message à vérifier en me mentionnant, ou écrivez /verifier suivi de l’information.',
            'en' => 'Reply to the message to check and mention me, or write /check followed by the information.',
            'sw' => 'Jibu ujumbe unaotaka kukagua na unitaje, au andika /thibitisha ikifuatiwa na habari.',
        ],
        'help' => [
            'fr' => "👋 RDC News Intelligence — veille et vérification de l’actualité.\n\n• Envoyez l’information à vérifier : texte, vocal ou capture d’écran.\n• Dans un groupe : répondez au message suspect en me mentionnant (« @moi vrai ? ») ou avec /verifier.\n• SUIVRE Goma sécurité → alertes sur une province, un thème ou un mot\n• NOTE Nord-Kivu → note de veille chaque matin\n• RÉSUMÉ Kinshasa → note des derniers jours\n• MES ALERTES · STOP\n\nLes réponses résument des articles datés et citent leurs sources ; elles ne remplacent pas les communiqués officiels.",
            'en' => "👋 RDC News Intelligence — news monitoring and checking for the DRC.\n\n• Send the information to check: text, voice note or screenshot.\n• In a group: reply to the suspicious message and mention me (“@me true?”) or use /check.\n• FOLLOW Goma security → alerts for a province, topic or word\n• NOTE North-Kivu → monitoring note every morning\n• SUMMARY Kinshasa → note of the last days\n• MY ALERTS · STOP\n\nAnswers summarise dated articles and cite their sources; they do not replace official statements.",
            'sw' => "👋 RDC News Intelligence — ufuatiliaji na ukaguzi wa habari za DRC.\n\n• Tuma habari unayotaka kukagua: maandishi, ujumbe wa sauti au picha ya skrini.\n• Kwenye kikundi: jibu ujumbe unaotiliwa shaka na unitaje (« @mimi kweli? ») au tumia /thibitisha.\n• FUATILIA Goma usalama → arifa kuhusu mkoa, mada au neno\n• NOTE Kivu-Kaskazini → muhtasari kila asubuhi\n• MUHTASARI Bukavu → muhtasari wa siku za karibuni\n• ARIFA ZANGU · ACHA\n\nMajibu yanafupisha makala zenye tarehe na kutaja vyanzo vyake; hayachukui nafasi ya taarifa rasmi.",
        ],
    ];

    public static function lang(?string $lang): string
    {
        return in_array($lang, self::LANGS, true) ? $lang : 'fr';
    }

    public static function t(string $lang, string $key, mixed ...$args): string
    {
        $text = self::T[$key][self::lang($lang)] ?? self::T[$key]['fr'] ?? $key;

        return [] === $args ? $text : vsprintf($text, $args);
    }
}
