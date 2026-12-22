<?php

declare(strict_types=1);

namespace App\Security;

use App\Entity\User;
use App\Exception\BusinessRuleViolationException;
use App\Mailer\AccountMailer;
use App\Repository\UserRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\Exception\SignedUriException;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\UriSigner;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Vérification de l'email à l'inscription (issue #36), par un lien signé (UriSigner).
 *
 * La signature (HMAC avec APP_SECRET) empêche de forger ou de modifier le lien. Il contient une
 * empreinte de l'email : si l'adresse change entre-temps (#41), l'ancien lien ne vaut plus rien.
 */
final readonly class EmailVerifier
{
    public const string ROUTE = 'api_verify_email';
    private const string FRONT_PAGE = '/verify-email';
    private const string LIFETIME = 'PT24H';

    public function __construct(
        private UriSigner $uriSigner,
        private UrlGeneratorInterface $urlGenerator,
        private AccountMailer $mailer,
        private TranslatorInterface $translator,
        private UserRepository $users,
        private EntityManagerInterface $entityManager,
        #[Autowire(env: 'DEFAULT_URI')]
        private string $frontUrl,
    ) {
    }

    /**
     * Le lien ouvre une page du front, qui transmet la query string signée à l'API : le visiteur voit
     * une confirmation plutôt que la réponse brute de l'API.
     */
    public function sendVerificationEmail(User $user): void
    {
        $url = $this->urlGenerator->generate(self::ROUTE, [
            'id' => (string) $user->getId(),
            'email' => $this->fingerprint((string) $user->getEmail()),
        ], UrlGeneratorInterface::ABSOLUTE_URL);
        $signedUrl = $this->uriSigner->sign($url, new \DateInterval(self::LIFETIME));

        $query = mb_substr($signedUrl, (int) mb_strpos($signedUrl, '?'));

        $this->mailer->sendVerification($user, mb_rtrim($this->frontUrl, '/').self::FRONT_PAGE.$query);
    }

    /**
     * Marque le compte comme vérifié. Idempotent : rouvrir un lien valide ne fait rien de plus.
     *
     * @throws BusinessRuleViolationException lien absent, modifié, expiré, ou email changé depuis
     */
    public function verify(Request $request): User
    {
        try {
            $this->uriSigner->verify($request);
        } catch (SignedUriException $exception) {
            throw $this->invalidLink($exception);
        }

        $user = $this->users->find($request->query->getString('id'));
        if (!$user instanceof User
            || !hash_equals($this->fingerprint((string) $user->getEmail()), $request->query->getString('email'))) {
            throw $this->invalidLink();
        }

        if (!$user->isVerified()) {
            $user->setVerified(true);
            $this->entityManager->flush();
        }

        return $user;
    }

    private function fingerprint(string $email): string
    {
        return hash('sha256', $email);
    }

    /**
     * Même réponse quelle que soit la cause : rien à apprendre en tâtonnant.
     */
    private function invalidLink(?\Throwable $previous = null): BusinessRuleViolationException
    {
        return new BusinessRuleViolationException(
            $this->translator->trans('user.verification_link_invalid', domain: 'security'),
            $previous,
        );
    }
}
