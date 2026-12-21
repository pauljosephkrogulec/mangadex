<?php

declare(strict_types=1);

namespace App\MessageHandler;

use App\Entity\User;
use App\Mailer\AccountMailer;
use App\Message\RequestPasswordReset;
use App\Repository\UserRepository;
use App\Security\AccountTokenManager;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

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
        private AccountMailer $mailer,
    ) {
    }

    public function __invoke(RequestPasswordReset $message): void
    {
        $user = $this->users->findOneBy(['email' => $message->email]);
        if (!$user instanceof User) {
            return;
        }

        $this->mailer->sendPasswordReset($user, $this->tokens->createLink(AccountTokenManager::RESET_PASSWORD, $user), $message->locale);
    }
}
