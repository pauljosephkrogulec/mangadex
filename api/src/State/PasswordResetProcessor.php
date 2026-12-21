<?php

declare(strict_types=1);

namespace App\State;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use App\ApiResource\PasswordReset;
use App\Security\AccountTokenManager;
use Doctrine\ORM\EntityManagerInterface;
use Gesdinet\JWTRefreshTokenBundle\Model\RevokeRefreshTokenManagerInterface;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

/**
 * Enregistre le nouveau mot de passe et déconnecte toutes les sessions (issue #41) : si le compte a été
 * volé, le voleur ne peut plus renouveler son JWT, qui expire au bout de 15 minutes.
 *
 * @implements ProcessorInterface<PasswordReset, null>
 */
final readonly class PasswordResetProcessor implements ProcessorInterface
{
    public function __construct(
        private AccountTokenManager $tokens,
        private UserPasswordHasherInterface $passwordHasher,
        private EntityManagerInterface $entityManager,
        private RevokeRefreshTokenManagerInterface $refreshTokens,
    ) {
    }

    public function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): null
    {
        [$user] = $this->tokens->verify(AccountTokenManager::RESET_PASSWORD, $data->token);

        $this->entityManager->wrapInTransaction(function () use ($user, $data): void {
            $user->setPassword($this->passwordHasher->hashPassword($user, $data->plainPassword));
            // Le lien a été reçu à cette adresse : elle est donc vérifiée.
            $user->setVerified(true);
            $this->refreshTokens->revokeAllForUser($user);
        });

        return null;
    }
}
