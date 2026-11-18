<?php

declare(strict_types=1);

namespace App\Domain\User;

final class User
{
    public function __construct(
        private ?int $id,
        private string $email,
        private string $passwordHash,
        private array $roles = ['ROLE_ADMIN'],
    ) {
    }

    public function id(): ?int
    {
        return $this->id;
    }

    public function email(): string
    {
        return $this->email;
    }

    public function passwordHash(): string
    {
        return $this->passwordHash;
    }

    /** @return list<string> */
    public function roles(): array
    {
        return $this->roles;
    }
}
