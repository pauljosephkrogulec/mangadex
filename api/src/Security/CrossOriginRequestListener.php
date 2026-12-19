<?php

declare(strict_types=1);

namespace App\Security;

use App\Exception\CrossOriginRequestException;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Protection CSRF (issue #37). Le navigateur joint les cookies d'authentification tout seul : un site
 * tiers pourrait donc écrire au nom de l'utilisateur. On refuse les écritures venues d'une autre origine,
 * en complément de `SameSite`. Pas de jeton CSRF : il faudrait une session, l'API n'en a pas.
 *
 * `Sec-Fetch-Site` et `Origin` sont posés par le navigateur, une page ne peut pas les falsifier.
 */
// Après le choix de la langue (16, 15), avant le firewall (8) qui traite login, refresh et logout.
#[AsEventListener(priority: 10)]
final readonly class CrossOriginRequestListener
{
    public function __construct(
        private TranslatorInterface $translator,
        #[Autowire(env: 'CORS_ALLOW_ORIGIN')]
        private string $allowedOrigin,
    ) {
    }

    public function __invoke(RequestEvent $event): void
    {
        $request = $event->getRequest();
        if (!$event->isMainRequest() || $request->isMethodSafe() || !str_starts_with($request->getPathInfo(), '/api/')) {
            return;
        }

        if (!$this->isTrusted($request)) {
            throw new CrossOriginRequestException($this->translator->trans('csrf.cross_origin', domain: 'security'));
        }
    }

    private function isTrusted(Request $request): bool
    {
        $fetchSite = $request->headers->get('Sec-Fetch-Site');
        if ('same-origin' === $fetchSite) {
            return true;
        }

        $origin = $request->headers->get('Origin');
        if (null === $origin) {
            // Ni l'un ni l'autre : client hors navigateur (curl, serveur), qui n'a pas de cookies à détourner.
            return null === $fetchSite;
        }

        // Même regex que NelmioCorsBundle : les origines autorisées ne sont définies qu'à un endroit.
        return $request->getSchemeAndHttpHost() === $origin
            || 1 === preg_match('{'.$this->allowedOrigin.'}i', $origin);
    }
}
