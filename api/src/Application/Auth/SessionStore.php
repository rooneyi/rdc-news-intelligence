<?php

declare(strict_types=1);

namespace App\Application\Auth;

use Doctrine\DBAL\Connection;

/**
 * Sessions de connexion : le navigateur garde un jeton aléatoire de 256 bits,
 * la base n'en garde que l'empreinte SHA-256. Une fuite de la base ne permet donc
 * pas de se connecter. Durée de vie fixe (12 h par défaut), révocable.
 */
final class SessionStore
{
    public const TTL = '12 hours';

    public function __construct(private readonly Connection $db)
    {
    }

    public function open(int $userId, ?string $ip, ?string $userAgent): string
    {
        $token = rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');
        $now = new \DateTimeImmutable();
        $this->db->insert('auth_sessions', [
            'user_id' => $userId,
            'token_hash' => self::hash($token),
            'created_at' => $now->format('Y-m-d H:i:s'),
            'last_used_at' => $now->format('Y-m-d H:i:s'),
            'expires_at' => $now->modify('+'.self::TTL)->format('Y-m-d H:i:s'),
            'ip' => null !== $ip ? mb_substr($ip, 0, 45) : null,
            'user_agent' => null !== $userAgent ? mb_substr($userAgent, 0, 255) : null,
        ]);
        // Ménage opportuniste des sessions expirées.
        $this->db->executeStatement('DELETE FROM auth_sessions WHERE expires_at < :now', ['now' => $now->format('Y-m-d H:i:s')]);

        return $token;
    }

    /** @return array{id: int, email: string, roles: list<string>, expiresAt: string}|null */
    public function find(string $token): ?array
    {
        if (strlen($token) < 40 || strlen($token) > 64) {
            return null;
        }
        $row = $this->db->fetchAssociative(
            'SELECT u.id, u.email, u.roles, s.expires_at FROM auth_sessions s JOIN users u ON u.id = s.user_id
             WHERE s.token_hash = :h AND s.expires_at > :now',
            ['h' => self::hash($token), 'now' => (new \DateTimeImmutable())->format('Y-m-d H:i:s')],
        );
        if (false === $row) {
            return null;
        }
        $this->db->executeStatement('UPDATE auth_sessions SET last_used_at = :now WHERE token_hash = :h', ['h' => self::hash($token), 'now' => (new \DateTimeImmutable())->format('Y-m-d H:i:s')]);

        return [
            'id' => (int) $row['id'],
            'email' => (string) $row['email'],
            'roles' => array_values(array_filter(array_map('trim', explode(',', (string) $row['roles'])))),
            'expiresAt' => (new \DateTimeImmutable((string) $row['expires_at']))->format(\DateTimeInterface::ATOM),
        ];
    }

    public function close(string $token): void
    {
        $this->db->executeStatement('DELETE FROM auth_sessions WHERE token_hash = :h', ['h' => self::hash($token)]);
    }

    public function closeAllFor(int $userId): int
    {
        return (int) $this->db->executeStatement('DELETE FROM auth_sessions WHERE user_id = :u', ['u' => $userId]);
    }

    private static function hash(string $token): string
    {
        return hash('sha256', $token);
    }
}
