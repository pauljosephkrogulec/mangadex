<?php

declare(strict_types=1);

namespace App\Security;

use Lexik\Bundle\JWTAuthenticationBundle\Event\AuthenticationFailureEvent;
use Lexik\Bundle\JWTAuthenticationBundle\Events;
use Lexik\Bundle\JWTAuthenticationBundle\Response\JWTAuthenticationFailureResponse;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Security\Core\Exception\TooManyLoginAttemptsAuthenticationException;

/**
 * Trop de tentatives de connexion (`login_throttling`, issue #42) : 429 avec `Retry-After`. Sans cela,
 * LexikJWTAuthenticationBundle répond 401, comme pour un mauvais mot de passe.
 */
#[AsEventListener(event: Events::AUTHENTICATION_FAILURE)]
final readonly class LoginThrottlingResponseListener
{
    public function __invoke(AuthenticationFailureEvent $event): void
    {
        $exception = $event->getException();
        $response = $event->getResponse();
        if (!$exception instanceof TooManyLoginAttemptsAuthenticationException || !$response instanceof JWTAuthenticationFailureResponse) {
            return;
        }

        // Le message, déjà traduit, est gardé.
        $throttled = new JWTAuthenticationFailureResponse($response->getMessage(), Response::HTTP_TOO_MANY_REQUESTS);
        $throttled->headers->remove('WWW-Authenticate');
        $minutes = $exception->getMessageData()['%count%'] ?? null;
        // Symfony ne donne ici qu'un nombre de minutes, arrondi au supérieur.
        $throttled->headers->set('Retry-After', (string) (60 * (\is_int($minutes) ? max(1, $minutes) : 1)));
        $event->setResponse($throttled);
    }
}
