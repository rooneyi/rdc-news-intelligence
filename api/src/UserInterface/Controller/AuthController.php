<?php

declare(strict_types=1);

namespace App\UserInterface\Controller;

use App\Application\Auth\SessionStore;
use App\Infrastructure\Persistence\Doctrine\Entity\UserEntity;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Symfony\Component\RateLimiter\RateLimiterFactory;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Connexion par e-mail et mot de passe.
 *
 * - Message d'erreur identique que le compte existe ou non, et temps de réponse comparable
 *   (un hachage est toujours calculé).
 * - Limitation : 5 essais par compte et par IP, 20 par IP, sur 15 minutes.
 * - Le jeton de session est renvoyé une seule fois ; seule son empreinte est stockée.
 */
final class AuthController
{
    private const GENERIC_ERROR = 'Adresse e-mail ou mot de passe incorrect.';

    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly UserPasswordHasherInterface $hasher,
        private readonly SessionStore $sessions,
        #[Autowire(service: 'limiter.login_account')]
        private readonly RateLimiterFactory $accountLimiter,
        #[Autowire(service: 'limiter.login_ip')]
        private readonly RateLimiterFactory $ipLimiter,
        private readonly LoggerInterface $logger,
    ) {
    }

    #[Route('/api/v1/auth/login', name: 'api_v1_auth_login', methods: ['POST'])]
    public function login(Request $request): JsonResponse
    {
        $body = json_decode($request->getContent(), true);
        $email = is_array($body) ? strtolower(trim((string) ($body['email'] ?? ''))) : '';
        $password = is_array($body) ? (string) ($body['password'] ?? '') : '';
        if ('' === $email || '' === $password || mb_strlen($email) > 180 || mb_strlen($password) > 4096) {
            return new JsonResponse(['error' => 'Adresse e-mail et mot de passe requis.'], Response::HTTP_BAD_REQUEST);
        }

        $ip = $request->getClientIp() ?? 'inconnue';
        $byIp = $this->ipLimiter->create($ip)->consume();
        $accountLimiter = $this->accountLimiter->create(hash('sha256', $email.'|'.$ip));
        $byAccount = $accountLimiter->consume();
        if (!$byIp->isAccepted() || !$byAccount->isAccepted()) {
            $retry = max($byIp->getRetryAfter()->getTimestamp(), $byAccount->getRetryAfter()->getTimestamp()) - time();
            $this->logger->warning('Connexion bloquée (trop d’essais)', ['ip' => $ip]);

            return new JsonResponse(
                ['error' => sprintf('Trop de tentatives. Réessayez dans %d minute(s).', max(1, (int) ceil($retry / 60)))],
                Response::HTTP_TOO_MANY_REQUESTS,
                ['Retry-After' => (string) max(1, $retry)],
            );
        }

        $user = $this->em->getRepository(UserEntity::class)->findOneBy(['email' => $email]);
        if (null === $user) {
            // Même coût qu'une vraie vérification : on ne révèle pas quels comptes existent.
            $this->hasher->hashPassword(new UserEntity(), $password);
            $this->logger->notice('Échec de connexion', ['ip' => $ip]);

            return new JsonResponse(['error' => self::GENERIC_ERROR], Response::HTTP_UNAUTHORIZED);
        }
        if (!$this->hasher->isPasswordValid($user, $password)) {
            $this->logger->notice('Échec de connexion', ['ip' => $ip, 'user' => $user->getId()]);

            return new JsonResponse(['error' => self::GENERIC_ERROR], Response::HTTP_UNAUTHORIZED);
        }

        if ($this->hasher->needsRehash($user)) {
            $user->setPassword($this->hasher->hashPassword($user, $password));
        }
        $accountLimiter->reset();
        $user->markLogin();
        $this->em->flush();

        $token = $this->sessions->open((int) $user->getId(), $request->getClientIp(), $request->headers->get('User-Agent'));
        $session = $this->sessions->find($token);

        return new JsonResponse([
            'token' => $token,
            'user' => ['email' => $user->getEmail(), 'roles' => $user->getRoles()],
            'expiresAt' => $session['expiresAt'] ?? null,
        ], Response::HTTP_OK, ['Cache-Control' => 'no-store']);
    }

    #[Route('/api/v1/auth/me', name: 'api_v1_auth_me', methods: ['GET'])]
    public function me(Request $request): JsonResponse
    {
        $session = $this->sessions->find(self::bearer($request));
        if (null === $session) {
            return new JsonResponse(['error' => 'Session expirée ou invalide.'], Response::HTTP_UNAUTHORIZED);
        }

        return new JsonResponse(
            ['user' => ['email' => $session['email'], 'roles' => $session['roles']], 'expiresAt' => $session['expiresAt']],
            Response::HTTP_OK,
            ['Cache-Control' => 'no-store'],
        );
    }

    #[Route('/api/v1/auth/logout', name: 'api_v1_auth_logout', methods: ['POST'])]
    public function logout(Request $request): Response
    {
        $token = self::bearer($request);
        if ('' !== $token) {
            $this->sessions->close($token);
        }

        return new Response(null, Response::HTTP_NO_CONTENT);
    }

    private static function bearer(Request $request): string
    {
        $header = (string) $request->headers->get('Authorization', '');

        return str_starts_with($header, 'Bearer ') ? trim(substr($header, 7)) : '';
    }
}
