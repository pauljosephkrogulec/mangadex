<?php

declare(strict_types=1);

namespace App\State;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use App\ApiResource\EmailChange;
use App\Entity\User;
use App\Mailer\AccountMailer;
use App\Security\AccountTokenManager;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;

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
        private AccountMailer $mailer,
    ) {
    }

    public function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): null
    {
        $user = $this->security->getUser();
        if (!$user instanceof User) {
            throw new AccessDeniedException();
        }

        $this->mailer->sendEmailChange($user, $data->email, $this->tokens->createLink(AccountTokenManager::CHANGE_EMAIL, $user, $data->email));
        // Prévenu avant le changement, le titulaire peut encore l'empêcher en réinitialisant son mot de passe.
        $this->mailer->sendEmailChangeNotice($user, $data->email);

        return null;
    }
}
