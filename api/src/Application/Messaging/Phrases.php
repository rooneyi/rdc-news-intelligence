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
        'nothing_advice' => [
            'fr' => 'Cela ne prouve pas qu’elle est fausse, mais prudence avant de la partager : attendez un média reconnu ou une source officielle.',
            'en' => 'This does not prove it is false, but be careful before sharing it: wait for a recognised media outlet or an official source.',
            'sw' => 'Hii haithibitishi kwamba ni uongo, lakini kuwa mwangalifu kabla ya kuisambaza: subiri chombo cha habari kinachotambulika au chanzo rasmi.',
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
            'fr' => '⚠️ L’article le plus proche date du %s (il y a %d jours). Une information ancienne repartagée comme nouvelle est une ruse fréquente.',
            'en' => '⚠️ The closest article dates from %s (%d days ago). Old news reshared as new is a common trick.',
            'sw' => '⚠️ Makala iliyo karibu zaidi ni ya tarehe %s (siku %d zilizopita). Habari ya zamani kusambazwa kama mpya ni hila ya kawaida.',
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
            'fr' => '🔎 Ce message transféré circule. Voici ce qu’en disent les médias suivis :',
            'en' => '🔎 This forwarded message is circulating. Here is what the media we follow say:',
            'sw' => '🔎 Ujumbe huu uliotumwa unasambaa. Hivi ndivyo vyombo vya habari tunavyofuatilia vinavyosema:',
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
