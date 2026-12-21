<?php

declare(strict_types=1);

namespace App\Security;

use App\Entity\User;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Exception\CustomUserMessageAccountStatusException;
use Symfony\Component\Security\Core\User\UserCheckerInterface;
use Symfony\Component\Security\Core\User\UserInterface;

/**
 * Refuse la connexion tant que l'email n'est pas vérifié (issue #36).
 *
 * Contrôle fait après la vérification du mot de passe : avant, un inconnu pourrait savoir qu'un
 * username existe et n'est pas confirmé sans en connaître le mot de passe (énumération de comptes).
 */
final class UserChecker implements UserCheckerInterface
{
    public function checkPreAuth(UserInterface $user): void
    {
    }

    public function checkPostAuth(UserInterface $user, ?TokenInterface $token = null): void
    {
        // Les comptes en mémoire des tests ne sont pas des App\Entity\User.
        if (!$user instanceof User) {
            return;
        }

        if (!$user->isVerified()) {
            throw new CustomUserMessageAccountStatusException('user.not_verified');
        }
    }
}
