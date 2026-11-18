<?php

declare(strict_types=1);

namespace App\Tests\Integration;

use Doctrine\DBAL\Connection;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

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
        $this->db->executeStatement('TRUNCATE articles, source_ratings, check_requests RESTART IDENTITY');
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

    /** @param array<string, string> $headers */
    protected function request(string $method, string $uri, array $headers = [], ?string $body = null): Response
    {
        $server = [];
        foreach ($headers as $name => $value) {
            $server['HTTP_'.strtoupper(str_replace('-', '_', $name))] = $value;
        }
        $request = Request::create($uri, $method, [], [], [], $server + ['CONTENT_TYPE' => 'application/json'], $body);

        return self::$kernel->handle($request);
    }
}
