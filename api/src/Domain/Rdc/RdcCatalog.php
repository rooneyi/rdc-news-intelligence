<?php

declare(strict_types=1);

namespace App\Domain\Rdc;

/**
 * Référentiel RDC partagé par l'API et le frontend : 26 provinces (découpage 2015) et thèmes de veille.
 * Les codes sont identiques à ceux du service ML (ml/app/services/rdc).
 */
final class RdcCatalog
{
    /** @var array<string, array{name: string, capital: string, region: string}> */
    public const PROVINCES = [
        'KN' => ['name' => 'Kinshasa', 'capital' => 'Kinshasa', 'region' => 'Ouest'],
        'KC' => ['name' => 'Kongo-Central', 'capital' => 'Matadi', 'region' => 'Ouest'],
        'KG' => ['name' => 'Kwango', 'capital' => 'Kenge', 'region' => 'Ouest'],
        'KL' => ['name' => 'Kwilu', 'capital' => 'Bandundu', 'region' => 'Ouest'],
        'MN' => ['name' => 'Mai-Ndombe', 'capital' => 'Inongo', 'region' => 'Ouest'],
        'KS' => ['name' => 'Kasaï', 'capital' => 'Tshikapa', 'region' => 'Centre'],
        'KE' => ['name' => 'Kasaï-Central', 'capital' => 'Kananga', 'region' => 'Centre'],
        'KO' => ['name' => 'Kasaï-Oriental', 'capital' => 'Mbuji-Mayi', 'region' => 'Centre'],
        'LO' => ['name' => 'Lomami', 'capital' => 'Kabinda', 'region' => 'Centre'],
        'SA' => ['name' => 'Sankuru', 'capital' => 'Lusambo', 'region' => 'Centre'],
        'MA' => ['name' => 'Maniema', 'capital' => 'Kindu', 'region' => 'Est'],
        'SK' => ['name' => 'Sud-Kivu', 'capital' => 'Bukavu', 'region' => 'Est'],
        'NK' => ['name' => 'Nord-Kivu', 'capital' => 'Goma', 'region' => 'Est'],
        'IT' => ['name' => 'Ituri', 'capital' => 'Bunia', 'region' => 'Est'],
        'HU' => ['name' => 'Haut-Uele', 'capital' => 'Isiro', 'region' => 'Nord-Est'],
        'BU' => ['name' => 'Bas-Uele', 'capital' => 'Buta', 'region' => 'Nord-Est'],
        'TO' => ['name' => 'Tshopo', 'capital' => 'Kisangani', 'region' => 'Nord-Est'],
        'MO' => ['name' => 'Mongala', 'capital' => 'Lisala', 'region' => 'Nord-Ouest'],
        'NU' => ['name' => 'Nord-Ubangi', 'capital' => 'Gbadolite', 'region' => 'Nord-Ouest'],
        'SU' => ['name' => 'Sud-Ubangi', 'capital' => 'Gemena', 'region' => 'Nord-Ouest'],
        'EQ' => ['name' => 'Équateur', 'capital' => 'Mbandaka', 'region' => 'Nord-Ouest'],
        'TU' => ['name' => 'Tshuapa', 'capital' => 'Boende', 'region' => 'Nord-Ouest'],
        'HL' => ['name' => 'Haut-Lomami', 'capital' => 'Kamina', 'region' => 'Sud-Est'],
        'LU' => ['name' => 'Lualaba', 'capital' => 'Kolwezi', 'region' => 'Sud-Est'],
        'HK' => ['name' => 'Haut-Katanga', 'capital' => 'Lubumbashi', 'region' => 'Sud-Est'],
        'TA' => ['name' => 'Tanganyika', 'capital' => 'Kalemie', 'region' => 'Sud-Est'],
    ];

    /** @var array<string, array{label: string, sensitivity: string}> */
    public const THEMES = [
        'sante' => ['label' => 'Santé et épidémies', 'sensitivity' => 'high'],
        'securite' => ['label' => 'Sécurité et conflits', 'sensitivity' => 'high'],
        'humanitaire' => ['label' => 'Humanitaire et catastrophes', 'sensitivity' => 'high'],
        'politique' => ['label' => 'Politique et élections', 'sensitivity' => 'normal'],
        'economie' => ['label' => 'Économie, mines et prix', 'sensitivity' => 'normal'],
        'justice' => ['label' => 'Justice et droits humains', 'sensitivity' => 'normal'],
        'environnement' => ['label' => 'Environnement et climat', 'sensitivity' => 'normal'],
    ];

    public const LANGS = [
        'fr' => 'français',
        'en' => 'anglais',
        'sw' => 'kiswahili',
        'ln' => 'lingala',
        'lua' => 'tshiluba',
        'kg' => 'kikongo',
    ];

    public static function isProvince(string $code): bool
    {
        return isset(self::PROVINCES[strtoupper($code)]);
    }

    public static function isTheme(string $code): bool
    {
        return isset(self::THEMES[strtolower($code)]);
    }

    /**
     * Filtre une liste brute (« NK, sk ,XX ») vers des codes province valides.
     *
     * @param list<string>|string|null $raw
     *
     * @return list<string>
     */
    public static function provinces(array|string|null $raw): array
    {
        $items = is_array($raw) ? $raw : explode(',', (string) $raw);
        $out = [];
        foreach ($items as $item) {
            $code = strtoupper(trim((string) $item));
            if ('' !== $code && self::isProvince($code) && !in_array($code, $out, true)) {
                $out[] = $code;
            }
        }

        return $out;
    }

    /**
     * @param list<string>|string|null $raw
     *
     * @return list<string>
     */
    public static function themes(array|string|null $raw): array
    {
        $items = is_array($raw) ? $raw : explode(',', (string) $raw);
        $out = [];
        foreach ($items as $item) {
            $code = strtolower(trim((string) $item));
            if ('' !== $code && self::isTheme($code) && !in_array($code, $out, true)) {
                $out[] = $code;
            }
        }

        return $out;
    }

    /**
     * Recherche une province par nom, chef-lieu ou code (« goma », « Nord Kivu », « NK »).
     */
    public static function findProvince(string $needle): ?string
    {
        $n = self::fold($needle);
        if ('' === $n) {
            return null;
        }
        foreach (self::PROVINCES as $code => $p) {
            if ($n === strtolower($code) || $n === self::fold($p['name']) || $n === self::fold($p['capital'])) {
                return $code;
            }
        }

        return null;
    }

    public static function findTheme(string $needle): ?string
    {
        $n = self::fold($needle);
        $aliases = [
            'sante' => ['sante', 'maladie', 'ebola', 'mpox', 'cholera', 'epidemie', 'afya', 'bokono'],
            'securite' => ['securite', 'guerre', 'conflit', 'attaque', 'm23', 'adf', 'vita', 'bitumba', 'usalama'],
            'humanitaire' => ['humanitaire', 'inondation', 'deplaces', 'refugies'],
            'politique' => ['politique', 'election', 'elections', 'ceni', 'uchaguzi', 'maponami'],
            'economie' => ['economie', 'prix', 'mines', 'dollar', 'franc', 'bei', 'ntalo'],
            'justice' => ['justice', 'proces', 'tribunal'],
            'environnement' => ['environnement', 'climat', 'foret'],
        ];
        foreach ($aliases as $code => $words) {
            if (in_array($n, $words, true)) {
                return $code;
            }
        }

        return null;
    }

    /** @return array<string, mixed> */
    public static function toArray(): array
    {
        $provinces = [];
        foreach (self::PROVINCES as $code => $p) {
            $provinces[] = ['code' => $code] + $p;
        }
        $themes = [];
        foreach (self::THEMES as $code => $t) {
            $themes[] = ['code' => $code] + $t;
        }
        $langs = [];
        foreach (self::LANGS as $code => $name) {
            $langs[] = ['code' => $code, 'name' => $name];
        }

        return ['provinces' => $provinces, 'themes' => $themes, 'langs' => $langs];
    }

    public static function fold(string $s): string
    {
        $s = trim(mb_strtolower($s));
        // Pas de dépendance à ext-intl : table des accents usuels du français.
        $s = strtr($s, [
            'à' => 'a', 'â' => 'a', 'ä' => 'a', 'é' => 'e', 'è' => 'e', 'ê' => 'e', 'ë' => 'e',
            'î' => 'i', 'ï' => 'i', 'ô' => 'o', 'ö' => 'o', 'ù' => 'u', 'û' => 'u', 'ü' => 'u',
            'ç' => 'c', 'ÿ' => 'y', '’' => "'",
        ]);

        return (string) preg_replace('/[\s\-_]+/', '-', $s);
    }
}
