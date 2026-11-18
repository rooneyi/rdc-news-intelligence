<?php

declare(strict_types=1);

namespace App\Infrastructure\Security;

use Symfony\Component\Security\Core\User\UserInterface;

/** Client de veille (ONG, rédaction, entreprise) authentifié par jeton d'API. */
final class AnalystUser implements UserInterface
{
    /** @param list<string> $roles */
    public function __construct(private readonly string $identifier, private readonly array $roles = ['ROLE_ANALYST'])
    {
    }

    public function getRoles(): array
    {
        return $this->roles;
    }

    public function eraseCredentials(): void
    {
    }

    public function getUserIdentifier(): string
    {
        return $this->identifier;
    }
}
