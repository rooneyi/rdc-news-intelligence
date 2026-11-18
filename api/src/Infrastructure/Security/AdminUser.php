<?php

declare(strict_types=1);

namespace App\Infrastructure\Security;

use Symfony\Component\Security\Core\User\UserInterface;

final class AdminUser implements UserInterface
{
    public function getUserIdentifier(): string
    {
        return 'admin';
    }

    public function getRoles(): array
    {
        return ['ROLE_ADMIN', 'ROLE_USER'];
    }

    public function eraseCredentials(): void
    {
    }
}
