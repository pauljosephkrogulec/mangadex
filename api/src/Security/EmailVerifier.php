<?php

declare(strict_types=1);

namespace App\Security;

use App\Entity\User;
use App\Exception\BusinessRuleViolationException;
use App\Repository\UserRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpFoundation\Exception\SignedUriException;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\UriSigner;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\Address;
use Symfony\Component\Mime\Email;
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
    private const string LIFETIME = 'PT24H';

    public function __construct(
        private UriSigner $uriSigner,
        private UrlGeneratorInterface $urlGenerator,
        private MailerInterface $mailer,
        private TranslatorInterface $translator,
        private UserRepository $users,
        private EntityManagerInterface $entityManager,
    ) {
    }

    public function sendVerificationEmail(User $user): void
    {
        $url = $this->urlGenerator->generate(self::ROUTE, [
            'id' => (string) $user->getId(),
            'email' => $this->fingerprint((string) $user->getEmail()),
        ], UrlGeneratorInterface::ABSOLUTE_URL);
        $signedUrl = $this->uriSigner->sign($url, new \DateInterval(self::LIFETIME));

        $this->mailer->send(new Email()
            ->to(new Address((string) $user->getEmail(), (string) $user->getUsername()))
            ->subject($this->translator->trans('verify_email.subject', domain: 'emails'))
            ->text($this->translator->trans('verify_email.body', [
                '%username%' => $user->getUsername(),
                '%url%' => $signedUrl,
            ], 'emails')));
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
