<?php

declare(strict_types=1);

namespace App\MessageHandler;

use App\Entity\User;
use App\Message\RequestPasswordReset;
use App\Repository\UserRepository;
use App\Security\AccountTokenManager;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;
use Symfony\Component\Mime\Address;
use Symfony\Component\Mime\Email;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Envoie le lien de réinitialisation si l'adresse a un compte (issue #41), sinon ne fait rien.
 *
 * La recherche du compte se fait ici et non dans la requête HTTP : celle-ci dure donc aussi longtemps
 * que le compte existe ou non, et ne révèle rien.
 */
#[AsMessageHandler]
final readonly class RequestPasswordResetHandler
{
    public function __construct(
        private UserRepository $users,
        private AccountTokenManager $tokens,
        private MailerInterface $mailer,
        private TranslatorInterface $translator,
    ) {
    }

    public function __invoke(RequestPasswordReset $message): void
    {
        $user = $this->users->findOneBy(['email' => $message->email]);
        if (!$user instanceof User) {
            return;
        }

        $this->mailer->send(new Email()
            ->to(new Address($message->email, (string) $user->getUsername()))
            ->subject($this->translator->trans('reset_password.subject', domain: 'emails', locale: $message->locale))
            ->text($this->translator->trans('reset_password.body', [
                '%username%' => $user->getUsername(),
                '%url%' => $this->tokens->createLink(AccountTokenManager::RESET_PASSWORD, $user),
            ], 'emails', $message->locale)));
    }
}
