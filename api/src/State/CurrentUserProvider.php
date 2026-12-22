<?php

declare(strict_types=1);

namespace App\State;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProviderInterface;
use App\ApiResource\CurrentUser;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\Security\Core\User\UserInterface;

/**
 * @implements ProviderInterface<CurrentUser>
 */
final readonly class CurrentUserProvider implements ProviderInterface
{
    public function __construct(
        private Security $security,
    ) {
    }

    public function provide(Operation $operation, array $uriVariables = [], array $context = []): ?CurrentUser
    {
        // Anonyme : la règle `security` de l'opération répond 401.
        $user = $this->security->getUser();

        return $user instanceof UserInterface ? new CurrentUser($user->getUserIdentifier(), array_values($user->getRoles())) : null;
    }
}
