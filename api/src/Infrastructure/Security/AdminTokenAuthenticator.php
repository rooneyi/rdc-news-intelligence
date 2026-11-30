<?php

declare(strict_types=1);

namespace App\Infrastructure\Security;

use App\Application\Auth\SessionStore;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Exception\AuthenticationException;
use Symfony\Component\Security\Core\Exception\CustomUserMessageAuthenticationException;
use Symfony\Component\Security\Http\Authenticator\AbstractAuthenticator;
use Symfony\Component\Security\Http\Authenticator\Passport\Badge\UserBadge;
use Symfony\Component\Security\Http\Authenticator\Passport\Passport;
use Symfony\Component\Security\Http\Authenticator\Passport\SelfValidatingPassport;
use Symfony\Component\Security\Http\EntryPoint\AuthenticationEntryPointInterface;

/**
 * Accès administration :
 * 1. session ouverte par e-mail et mot de passe (cas normal, interface web) ;
 * 2. jeton machine ADMIN_API_TOKEN, pour les scripts, seulement s'il fait au moins 32 caractères.
 */
final class AdminTokenAuthenticator extends AbstractAuthenticator implements AuthenticationEntryPointInterface
{
    public function __construct(
        #[Autowire('%env(default::ADMIN_API_TOKEN)%')]
        private readonly ?string $adminToken,
        private readonly SessionStore $sessions,
    ) {
    }

    public function start(Request $request, ?AuthenticationException $authException = null): Response
    {
        return new JsonResponse(['error' => 'Authentification administrateur requise'], Response::HTTP_UNAUTHORIZED);
    }

    public function supports(Request $request): ?bool
    {
        return str_starts_with($request->getPathInfo(), '/api/v1/admin');
    }

    public function authenticate(Request $request): Passport
    {
        $header = $request->headers->get('Authorization', '');
        $token = '';
        if (str_starts_with($header, 'Bearer ')) {
            $token = trim(substr($header, 7));
        }
        if ('' === $token) {
            $token = trim((string) $request->headers->get('X-Admin-Token', ''));
        }

        if ('' === $token) {
            throw new CustomUserMessageAuthenticationException('Session requise.');
        }

        $session = $this->sessions->find($token);
        if (null !== $session) {
            if (!in_array('ROLE_ADMIN', $session['roles'], true)) {
                throw new CustomUserMessageAuthenticationException('Compte sans droit d’administration.');
            }

            return new SelfValidatingPassport(new UserBadge($session['email'], static fn () => new SessionUser($session['email'], $session['roles'])));
        }

        $machine = (string) $this->adminToken;
        if (strlen($machine) >= 32 && hash_equals($machine, $token)) {
            return new SelfValidatingPassport(new UserBadge('admin', static fn (): AdminUser => new AdminUser()));
        }

        throw new CustomUserMessageAuthenticationException('Session expirée ou invalide.');
    }

    public function onAuthenticationSuccess(Request $request, TokenInterface $token, string $firewallName): ?Response
    {
        return null;
    }

    public function onAuthenticationFailure(Request $request, AuthenticationException $exception): ?Response
    {
        return new JsonResponse(['error' => 'Non autorisé'], Response::HTTP_UNAUTHORIZED);
    }
}
