<?php

declare(strict_types=1);

namespace App\State;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use App\ApiResource\EmailChange;
use App\Entity\User;
use App\Security\AccountTokenManager;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\Address;
use Symfony\Component\Mime\Email;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Envoie le lien de confirmation à la nouvelle adresse et un avertissement à l'ancienne (issue #41).
 * Le compte n'est pas modifié à ce stade.
 *
 * @implements ProcessorInterface<EmailChange, null>
 */
final readonly class EmailChangeRequestProcessor implements ProcessorInterface
{
    public function __construct(
        private Security $security,
        private AccountTokenManager $tokens,
        private MailerInterface $mailer,
        private TranslatorInterface $translator,
    ) {
    }

    public function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): null
    {
        $user = $this->security->getUser();
        if (!$user instanceof User) {
            throw new AccessDeniedException();
        }

        $this->send('change_email', $user, $data->email, [
            '%url%' => $this->tokens->createLink(AccountTokenManager::CHANGE_EMAIL, $user, $data->email),
        ]);
        // Prévenu avant le changement, le titulaire peut encore l'empêcher en réinitialisant son mot de passe.
        $this->send('change_email_notice', $user, (string) $user->getEmail(), ['%email%' => $data->email]);

        return null;
    }

    /**
     * @param array<string, string> $parameters
     */
    private function send(string $key, User $user, string $to, array $parameters): void
    {
        $username = (string) $user->getUsername();

        $this->mailer->send(new Email()
            ->to(new Address($to, $username))
            ->subject($this->translator->trans($key.'.subject', domain: 'emails'))
            ->text($this->translator->trans($key.'.body', ['%username%' => $username, ...$parameters], 'emails')));
    }
}
