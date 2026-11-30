<?php

declare(strict_types=1);

namespace App\Application\Auth;

/** Règles minimales d'un mot de passe d'administration. */
final class PasswordPolicy
{
    public const MIN_LENGTH = 12;

    /** @return list<string> problèmes trouvés, vide si le mot de passe convient */
    public static function check(string $password, string $email = ''): array
    {
        $issues = [];
        if (mb_strlen($password) < self::MIN_LENGTH) {
            $issues[] = sprintf('au moins %d caractères', self::MIN_LENGTH);
        }
        if (mb_strlen($password) > 4096) {
            $issues[] = 'au plus 4096 caractères';
        }
        $classes = (int) preg_match('/[a-z]/u', $password) + (int) preg_match('/[A-Z]/u', $password)
            + (int) preg_match('/\d/u', $password) + (int) preg_match('/[^a-zA-Z\d]/u', $password);
        if ($classes < 3) {
            $issues[] = 'trois types de caractères parmi minuscules, majuscules, chiffres et symboles';
        }
        $local = strtolower(strstr($email, '@', true) ?: '');
        if ('' !== $local && strlen($local) >= 4 && str_contains(strtolower($password), $local)) {
            $issues[] = 'ne pas contenir l’adresse e-mail';
        }

        return $issues;
    }
}
