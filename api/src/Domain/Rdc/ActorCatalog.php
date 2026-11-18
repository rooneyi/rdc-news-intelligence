<?php

declare(strict_types=1);

namespace App\Domain\Rdc;

/**
 * Acteurs suivis dans l'actualité congolaise : groupes armés, forces de sécurité, institutions,
 * organisations humanitaires, entreprises publiques, pays et organisations régionales.
 *
 * Volontairement limité aux organisations (pas de personnes) : on mesure la place d'un acteur
 * dans la couverture médiatique, on ne suit pas des individus.
 *
 * Chaque motif est une expression régulière PostgreSQL ; \m et \M marquent le début et la fin d'un mot.
 * `cs` = sensible à la casse (pour les sigles : « PAM » ne doit pas trouver « pamphlet »).
 */
final class ActorCatalog
{
    /** @var array<string, array{label: string, type: string, pattern: string, cs: bool}> */
    public const ACTORS = [
        // Groupes armés
        'm23' => ['label' => 'M23 / AFC', 'type' => 'groupe_arme', 'pattern' => '\mM23\M|\mAFC\M|Alliance Fleuve Congo', 'cs' => true],
        'adf' => ['label' => 'ADF', 'type' => 'groupe_arme', 'pattern' => '\mADF\M|\mISCAP\M', 'cs' => true],
        'codeco' => ['label' => 'CODECO', 'type' => 'groupe_arme', 'pattern' => '\mCODECO\M', 'cs' => true],
        'wazalendo' => ['label' => 'Wazalendo', 'type' => 'groupe_arme', 'pattern' => '\mwazalendo\M', 'cs' => false],
        'maimai' => ['label' => 'Maï-Maï', 'type' => 'groupe_arme', 'pattern' => '\mma[iï][- ]?ma[iï]\M', 'cs' => false],
        'fdlr' => ['label' => 'FDLR', 'type' => 'groupe_arme', 'pattern' => '\mFDLR\M', 'cs' => true],
        'twirwaneho' => ['label' => 'Twirwaneho', 'type' => 'groupe_arme', 'pattern' => '\mtwirwaneho\M', 'cs' => false],
        'mobondo' => ['label' => 'Mobondo', 'type' => 'groupe_arme', 'pattern' => '\mmobondo\M', 'cs' => false],
        // Forces de sécurité et missions
        'fardc' => ['label' => 'FARDC', 'type' => 'securite', 'pattern' => '\mFARDC\M', 'cs' => true],
        'pnc' => ['label' => 'Police nationale (PNC)', 'type' => 'securite', 'pattern' => '\mPNC\M|[Pp]olice nationale', 'cs' => true],
        'monusco' => ['label' => 'MONUSCO', 'type' => 'securite', 'pattern' => '\mMONUSCO\M', 'cs' => true],
        'samidrc' => ['label' => 'Force de la SADC', 'type' => 'securite', 'pattern' => '\mSAMIDRC\M|force de la SADC', 'cs' => false],
        // Institutions
        'presidence' => ['label' => 'Présidence', 'type' => 'institution', 'pattern' => '\mpr[ée]sidence\M|chef de l.[ée]tat', 'cs' => false],
        'gouvernement' => ['label' => 'Gouvernement', 'type' => 'institution', 'pattern' => '\mgouvernement\M|\mprimature\M|premi[eè]re? ministre', 'cs' => false],
        'assemblee' => ['label' => 'Assemblée nationale', 'type' => 'institution', 'pattern' => 'assembl[ée]e nationale', 'cs' => false],
        'senat' => ['label' => 'Sénat', 'type' => 'institution', 'pattern' => '\ms[ée]nat\M', 'cs' => false],
        'ceni' => ['label' => 'CENI', 'type' => 'institution', 'pattern' => '\mCENI\M', 'cs' => true],
        'cour_const' => ['label' => 'Cour constitutionnelle', 'type' => 'institution', 'pattern' => 'cour constitutionnelle', 'cs' => false],
        'bcc' => ['label' => 'Banque centrale (BCC)', 'type' => 'institution', 'pattern' => '\mBCC\M|[Bb]anque centrale du Congo', 'cs' => true],
        // Santé et humanitaire
        'insp' => ['label' => 'INSP', 'type' => 'humanitaire', 'pattern' => '\mINSP\M', 'cs' => true],
        'oms' => ['label' => 'OMS', 'type' => 'humanitaire', 'pattern' => '\mOMS\M|\mWHO\M|[Oo]rganisation mondiale de la sant', 'cs' => true],
        'ocha' => ['label' => 'OCHA', 'type' => 'humanitaire', 'pattern' => '\mOCHA\M', 'cs' => true],
        'hcr' => ['label' => 'HCR', 'type' => 'humanitaire', 'pattern' => '\mU?NHCR\M|\mHCR\M', 'cs' => true],
        'pam' => ['label' => 'PAM', 'type' => 'humanitaire', 'pattern' => '\mPAM\M|\mWFP\M|[Pp]rogramme alimentaire mondial', 'cs' => true],
        'msf' => ['label' => 'MSF', 'type' => 'humanitaire', 'pattern' => '\mMSF\M|[Mm][ée]decins [Ss]ans [Ff]ronti[eè]res', 'cs' => true],
        // Entreprises
        'gecamines' => ['label' => 'Gécamines', 'type' => 'entreprise', 'pattern' => '\mg[ée]camines\M', 'cs' => false],
        'snel' => ['label' => 'SNEL', 'type' => 'entreprise', 'pattern' => '\mSNEL\M', 'cs' => true],
        'regideso' => ['label' => 'REGIDESO', 'type' => 'entreprise', 'pattern' => '\mREGIDESO\M', 'cs' => false],
        // Pays et organisations régionales
        'rwanda' => ['label' => 'Rwanda', 'type' => 'international', 'pattern' => '\mrwanda', 'cs' => false],
        'ouganda' => ['label' => 'Ouganda', 'type' => 'international', 'pattern' => '\mou?ganda', 'cs' => false],
        'burundi' => ['label' => 'Burundi', 'type' => 'international', 'pattern' => '\mburundi', 'cs' => false],
        'angola' => ['label' => 'Angola', 'type' => 'international', 'pattern' => '\mangola', 'cs' => false],
        'usa' => ['label' => 'États-Unis', 'type' => 'international', 'pattern' => '[ée]tats-unis|\mwashington\M', 'cs' => false],
        'chine' => ['label' => 'Chine', 'type' => 'international', 'pattern' => '\mchine\M|\mchinois', 'cs' => false],
        'ue' => ['label' => 'Union européenne', 'type' => 'international', 'pattern' => 'union europ[ée]enne', 'cs' => false],
        'ua' => ['label' => 'Union africaine', 'type' => 'international', 'pattern' => 'union africaine', 'cs' => false],
        'eac' => ['label' => 'EAC', 'type' => 'international', 'pattern' => '\mEAC\M|[Cc]ommunaut[ée] d.[Aa]frique de l.[Ee]st', 'cs' => true],
    ];

    public const TYPES = [
        'groupe_arme' => 'Groupes armés',
        'securite' => 'Forces et missions',
        'institution' => 'Institutions',
        'humanitaire' => 'Santé et humanitaire',
        'entreprise' => 'Entreprises publiques',
        'international' => 'Pays et organisations',
    ];

    /** Même logique en PHP (tests, contrôle d'un article isolé). */
    public static function find(string $text): array
    {
        $out = [];
        foreach (self::ACTORS as $code => $a) {
            $re = '/'.str_replace(['\m', '\M', '/'], ['\b', '\b', '\/'], $a['pattern']).'/u'.($a['cs'] ? '' : 'i');
            if (1 === @preg_match($re, $text)) {
                $out[] = $code;
            }
        }

        return $out;
    }
}
