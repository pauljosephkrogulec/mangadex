<?php

declare(strict_types=1);

namespace App\Security;

use App\Entity\User;
use App\Exception\BusinessRuleViolationException;
use App\Repository\UserRepository;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\Exception\SignedUriException;
use Symfony\Component\HttpFoundation\UriSigner;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Jetons des liens envoyés par email pour réinitialiser un mot de passe ou changer d'adresse (issue #41).
 *
 * Rien en base : le jeton est une query string signée (UriSigner) et encodée. Il contient une empreinte
 * de l'email et du mot de passe actuels. L'utiliser change l'un des deux, donc il ne sert qu'une fois,
 * et tous les autres jetons du compte tombent avec lui.
 */
final readonly class AccountTokenManager
{
    /** Valeurs signées avec le jeton : celui d'un usage est refusé pour l'autre. Ce sont aussi les pages du front. */
    public const string RESET_PASSWORD = 'reset-password';
    public const string CHANGE_EMAIL = 'change-email';

    private const string LIFETIME = 'PT1H';

    public function __construct(
        private UriSigner $uriSigner,
        private UserRepository $users,
        private TranslatorInterface $translator,
        // URL du front, jamais l'hôte de la requête : avec un en-tête `Host` forgé, la victime
        // recevrait un lien qui livre son jeton au site de l'attaquant.
        #[Autowire(env: 'DEFAULT_URI')]
        private string $frontUrl,
    ) {
    }

    /**
     * Lien vers la page du front, qui renverra le jeton à l'API.
     */
    public function createLink(string $purpose, User $user, string $newEmail = ''): string
    {
        $signed = $this->uriSigner->sign('/'.$purpose.'?'.http_build_query([
            'id' => (string) $user->getId(),
            'state' => $this->fingerprint($user),
            'email' => $newEmail,
        ]), new \DateInterval(self::LIFETIME));
        $query = mb_substr($signed, mb_strlen('/'.$purpose.'?'));

        return mb_rtrim($this->frontUrl, '/').'/'.$purpose.'?token='.mb_rtrim(strtr(base64_encode($query), '+/', '-_'), '=');
    }

    /**
     * @return array{User, string} le compte et la nouvelle adresse (vide pour un mot de passe)
     *
     * @throws BusinessRuleViolationException jeton modifié, expiré, déjà utilisé ou prévu pour autre chose
     */
    public function verify(string $purpose, string $token): array
    {
        $query = (string) base64_decode(strtr($token, '-_', '+/'), true);
        try {
            $this->uriSigner->verify('/'.$purpose.'?'.$query);
        } catch (SignedUriException $exception) {
            throw $this->invalidToken($exception);
        }

        parse_str($query, $claims);
        ['id' => $id, 'state' => $state, 'email' => $email] = $claims + ['id' => '', 'state' => '', 'email' => ''];
        \assert(\is_string($id) && \is_string($state) && \is_string($email));

        $user = $this->users->find($id);
        if (!$user instanceof User || !hash_equals($this->fingerprint($user), $state)) {
            throw $this->invalidToken();
        }

        return [$user, $email];
    }

    /**
     * Même réponse quelle que soit la cause : rien à apprendre en tâtonnant.
     */
    public function invalidToken(?\Throwable $previous = null): BusinessRuleViolationException
    {
        return new BusinessRuleViolationException(
            $this->translator->trans('user.account_link_invalid', domain: 'security'),
            $previous,
        );
    }

    private function fingerprint(User $user): string
    {
        return hash('sha256', $user->getEmail().'|'.$user->getPassword());
    }
}
