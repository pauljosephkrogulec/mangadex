<?php

declare(strict_types=1);

namespace App\Controller;

use App\Security\EmailVerifier;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Cible du lien envoyé à l'inscription (issue #36). En GET parce qu'on l'ouvre depuis un client mail ;
 * sans risque puisque l'opération est idempotente et protégée par la signature du lien.
 * Un lien invalide ou expiré répond 422 en problem+json (BusinessRuleViolationException).
 */
final readonly class VerifyEmailController
{
    public function __construct(
        private EmailVerifier $emailVerifier,
    ) {
    }

    #[Route('/api/verify-email', name: EmailVerifier::ROUTE, methods: ['GET'])]
    public function __invoke(Request $request): Response
    {
        $this->emailVerifier->verify($request);

        $response = new Response(status: Response::HTTP_NO_CONTENT);
        $response->headers->set('Cache-Control', 'no-store');

        return $response;
    }
}
