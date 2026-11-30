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
 * Accès « veille » : jetons clients (VEILLE_API_TOKENS="nom:jeton,nom2:jeton2") session ouverte par e-mail et mot de passe, ou jeton machine administrateur.
 * Le nom sert d'identifiant dans les journaux, jamais le jeton.
 */
final class VeilleTokenAuthenticator extends AbstractAuthenticator implements AuthenticationEntryPointInterface
{
    public function __construct(
        #[Autowire('%env(default::ADMIN_API_TOKEN)%')]
        private readonly ?string $adminToken,
        private readonly SessionStore $sessions,
        #[Autowire('%env(default::VEILLE_API_TOKENS)%')]
        private readonly ?string $clientTokens = null,
    ) {
    }

    public function start(Request $request, ?AuthenticationException $authException = null): Response
    {
        return new JsonResponse(['error' => 'Jeton de veille requis'], Response::HTTP_UNAUTHORIZED);
    }

    public function supports(Request $request): ?bool
    {
        return str_starts_with($request->getPathInfo(), '/api/v1/veille');
    }

    public function authenticate(Request $request): Passport
    {
        $header = (string) $request->headers->get('Authorization', '');
        $token = str_starts_with($header, 'Bearer ') ? trim(substr($header, 7)) : '';
        if ('' === $token) {
            throw new CustomUserMessageAuthenticationException('Jeton manquant.');
        }
        $session = $this->sessions->find($token);
        if (null !== $session) {
            $roles = array_values(array_unique([...$session['roles'], 'ROLE_ANALYST']));

            return new SelfValidatingPassport(new UserBadge($session['email'], static fn () => new AnalystUser($session['email'], $roles)));
        }
        $machine = (string) $this->adminToken;
        if (strlen($machine) >= 32 && hash_equals($machine, $token)) {
            return new SelfValidatingPassport(new UserBadge('admin', static fn () => new AnalystUser('admin', ['ROLE_ADMIN', 'ROLE_ANALYST'])));
        }
        foreach (explode(',', (string) $this->clientTokens) as $pair) {
            $pair = trim($pair);
            if ('' === $pair) {
                continue;
            }
            [$name, $secret] = str_contains($pair, ':') ? explode(':', $pair, 2) : ['client', $pair];
            if (strlen($secret) >= 16 && hash_equals($secret, $token)) {
                $id = 'client:'.$name;

                return new SelfValidatingPassport(new UserBadge($id, static fn () => new AnalystUser($id)));
            }
        }
        throw new CustomUserMessageAuthenticationException('Jeton invalide.');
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
