<?php

declare(strict_types=1);

namespace App\Tests\Unit\Application;

use App\Application\Auth\PasswordPolicy;
use PHPUnit\Framework\TestCase;

final class PasswordPolicyTest extends TestCase
{
    public function testAcceptsALongMixedPassword(): void
    {
        self::assertSame([], PasswordPolicy::check('Kinshasa-Veille-2026', 'admin@rdc.test'));
    }

    public function testRejectsShortOrMonotonousPasswords(): void
    {
        self::assertNotSame([], PasswordPolicy::check('Court1!'));
        self::assertNotSame([], PasswordPolicy::check('toutenminusculeslongues'));
    }

    public function testRejectsPasswordsContainingTheEmail(): void
    {
        self::assertNotSame([], PasswordPolicy::check('Rooney-2026-Secret', 'rooney@esisalama.org'));
    }
}
