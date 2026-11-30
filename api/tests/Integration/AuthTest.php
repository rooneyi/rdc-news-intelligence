<?php

declare(strict_types=1);

namespace App\Tests\Integration;

use Symfony\Component\HttpFoundation\Response;

final class AuthTest extends DatabaseTestCase
{
    private const PASSWORD = 'Bukavu-Goma-2026!';

    /** IP distincte par test : les limiteurs de connexion gardent leur état entre les tests. */
    private string $ip;

    protected function setUp(): void
    {
        parent::setUp();
        $this->ip = '10.0.'.random_int(0, 254).'.'.random_int(1, 254);
        $this->createUser('veille@rdc.test', self::PASSWORD);
    }

    private function login(string $email, string $password): Response
    {
        return $this->request(
            'POST',
            '/api/v1/auth/login',
            [],
            json_encode(['email' => $email, 'password' => $password], JSON_THROW_ON_ERROR),
            ['REMOTE_ADDR' => $this->ip],
        );
    }

    public function testLoginOpensASessionThatUnlocksTheAdmin(): void
    {
        $response = $this->login('  Veille@RDC.test ', self::PASSWORD);
        $data = json_decode((string) $response->getContent(), true);

        self::assertSame(200, $response->getStatusCode());
        self::assertStringContainsString('no-store', (string) $response->headers->get('Cache-Control'));
        self::assertSame('veille@rdc.test', $data['user']['email']);
        self::assertGreaterThanOrEqual(43, strlen($data['token']));

        $auth = ['Authorization' => 'Bearer '.$data['token']];
        self::assertSame(200, $this->request('GET', '/api/v1/admin/activity', $auth)->getStatusCode());
        self::assertSame(200, $this->request('GET', '/api/v1/auth/me', $auth)->getStatusCode());
        self::assertNotNull($this->db->fetchOne("SELECT last_login_at FROM users WHERE email = 'veille@rdc.test'"));
    }

    public function testTokenIsStoredHashed(): void
    {
        $token = json_decode((string) $this->login('veille@rdc.test', self::PASSWORD)->getContent(), true)['token'];

        $stored = $this->db->fetchOne('SELECT token_hash FROM auth_sessions');

        self::assertSame(hash('sha256', $token), $stored);
        self::assertSame(0, (int) $this->db->fetchOne('SELECT COUNT(*) FROM auth_sessions WHERE token_hash = :t', ['t' => $token]));
    }

    public function testWrongPasswordAndUnknownAccountGiveTheSameAnswer(): void
    {
        $wrong = $this->login('veille@rdc.test', 'mauvais-mot-de-passe');
        $unknown = $this->login('personne@rdc.test', 'mauvais-mot-de-passe');

        self::assertSame(401, $wrong->getStatusCode());
        self::assertSame(401, $unknown->getStatusCode());
        self::assertSame($wrong->getContent(), $unknown->getContent());
    }

    public function testMissingFieldsAreRejected(): void
    {
        self::assertSame(400, $this->login('', '')->getStatusCode());
    }

    public function testTooManyAttemptsAreBlocked(): void
    {
        for ($i = 0; $i < 5; ++$i) {
            self::assertSame(401, $this->login('veille@rdc.test', 'essai-'.$i)->getStatusCode());
        }

        $blocked = $this->login('veille@rdc.test', self::PASSWORD);

        self::assertSame(429, $blocked->getStatusCode(), 'même le bon mot de passe est refusé pendant le blocage');
        self::assertNotNull($blocked->headers->get('Retry-After'));
    }

    public function testLogoutClosesTheSession(): void
    {
        $token = json_decode((string) $this->login('veille@rdc.test', self::PASSWORD)->getContent(), true)['token'];
        $auth = ['Authorization' => 'Bearer '.$token];

        self::assertSame(204, $this->request('POST', '/api/v1/auth/logout', $auth)->getStatusCode());
        self::assertSame(401, $this->request('GET', '/api/v1/admin/activity', $auth)->getStatusCode());
    }

    public function testExpiredSessionIsRefused(): void
    {
        $token = json_decode((string) $this->login('veille@rdc.test', self::PASSWORD)->getContent(), true)['token'];
        $this->db->executeStatement("UPDATE auth_sessions SET expires_at = :t", ['t' => (new \DateTimeImmutable('-1 minute'))->format('Y-m-d H:i:s')]);

        self::assertSame(401, $this->request('GET', '/api/v1/admin/activity', ['Authorization' => 'Bearer '.$token])->getStatusCode());
    }

    public function testAnalystCannotUseTheAdminButCanUseTheMonitoringSpace(): void
    {
        $this->createUser('analyste@rdc.test', self::PASSWORD, 'ROLE_ANALYST');
        $token = json_decode((string) $this->login('analyste@rdc.test', self::PASSWORD)->getContent(), true)['token'];
        $auth = ['Authorization' => 'Bearer '.$token];

        self::assertSame(401, $this->request('GET', '/api/v1/admin/activity', $auth)->getStatusCode());
        self::assertSame(200, $this->request('GET', '/api/v1/veille/digest', $auth)->getStatusCode());
    }

    public function testMachineTokenStillWorksForScripts(): void
    {
        $auth = ['Authorization' => 'Bearer machine-test-token-0123456789abcdef'];

        self::assertSame(200, $this->request('GET', '/api/v1/admin/activity', $auth)->getStatusCode());
    }
}
