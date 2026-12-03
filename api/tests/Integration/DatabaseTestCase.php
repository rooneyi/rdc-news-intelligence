<?php

declare(strict_types=1);

namespace App\Tests\Integration;

use App\Application\Auth\SessionStore;
use App\Infrastructure\Persistence\Doctrine\Entity\UserEntity;
use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

/**
 * Base PostgreSQL de test (<base>_test), migrée par « make api-test-db ».
 * Chaque test repart de tables vides.
 */
abstract class DatabaseTestCase extends KernelTestCase
{
    protected Connection $db;

    protected function setUp(): void
    {
        self::bootKernel();
        $this->db = self::getContainer()->get(Connection::class);
        $this->db->executeStatement('TRUNCATE articles, article_embeddings, source_ratings, check_requests, crawl_jobs, auth_sessions, users, story_summaries, veille_notes, note_subscriptions, published_rumours RESTART IDENTITY CASCADE');
    }

    /** @param array<string, mixed> $values */
    protected function insertArticle(array $values): int
    {
        $values += [
            'content' => 'Texte',
            'source_id' => 'actualite_cd',
            'created_at' => (new \DateTimeImmutable())->format('Y-m-d H:i:s'),
            'published_ts' => (new \DateTimeImmutable())->format('Y-m-d H:i:s'),
            'hash' => bin2hex(random_bytes(16)),
        ];
        $this->db->insert('articles', $values);

        return (int) $this->db->lastInsertId();
    }

    /** Crée un compte (sans passer par l'API) et renvoie son identifiant. */
    protected function createUser(string $email, string $password, string $role = 'ROLE_ADMIN'): int
    {
        $user = new UserEntity();
        $user->setEmail($email);
        $user->setRoles([$role]);
        $user->setPassword(self::getContainer()->get(UserPasswordHasherInterface::class)->hashPassword($user, $password));
        $em = self::getContainer()->get(EntityManagerInterface::class);
        $em->persist($user);
        $em->flush();

        return (int) $user->getId();
    }

    /** En-têtes d'une session administrateur ouverte directement (sans passer par la connexion). */
    protected function adminHeaders(): array
    {
        $id = $this->createUser('admin-'.bin2hex(random_bytes(3)).'@rdc.test', 'Mot-de-passe-Test-1');
        $token = self::getContainer()->get(SessionStore::class)->open($id, '127.0.0.1', 'phpunit');

        return ['Authorization' => 'Bearer '.$token];
    }

    /**
     * @param array<string, string> $headers
     * @param array<string, string> $serverExtra
     */
    protected function request(string $method, string $uri, array $headers = [], ?string $body = null, array $serverExtra = []): Response
    {
        $server = $serverExtra;
        foreach ($headers as $name => $value) {
            $server['HTTP_'.strtoupper(str_replace('-', '_', $name))] = $value;
        }
        $request = Request::create($uri, $method, [], [], [], $server + ['CONTENT_TYPE' => 'application/json'], $body);

        return self::$kernel->handle($request);
    }
}
