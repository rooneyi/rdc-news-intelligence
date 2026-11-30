<?php

declare(strict_types=1);

namespace App\Infrastructure\Security;

use Symfony\Component\Security\Core\User\UserInterface;

/** Utilisateur connecté par e-mail et mot de passe (session ouverte par /api/v1/auth/login). */
final class SessionUser implements UserInterface
{
    /** @param list<string> $roles */
    public function __construct(private readonly string $email, private readonly array $roles)
    {
    }

    public function getUserIdentifier(): string
    {
        return $this->email;
    }

    public function getRoles(): array
    {
        return array_values(array_unique([...$this->roles, 'ROLE_USER']));
    }

    public function eraseCredentials(): void
    {
    }
}
