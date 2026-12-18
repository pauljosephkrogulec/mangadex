<?php

declare(strict_types=1);

namespace App\State;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use App\Entity\User;
use App\Security\EmailVerifier;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

/**
 * Inscription (issue #36) : hashe le mot de passe en clair, l'efface, puis délègue la persistance
 * à Doctrine, puis envoie le lien de vérification. La connexion est refusée jusqu'à la confirmation.
 *
 * @implements ProcessorInterface<User, User>
 */
final readonly class UserRegistrationProcessor implements ProcessorInterface
{
    /**
     * @param ProcessorInterface<User, User> $persistProcessor
     */
    public function __construct(
        #[Autowire(service: 'api_platform.doctrine.orm.state.persist_processor')]
        private ProcessorInterface $persistProcessor,
        private UserPasswordHasherInterface $passwordHasher,
        private EmailVerifier $emailVerifier,
    ) {
    }

    public function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): User
    {
        // La validation (groupe user:register) a déjà garanti un mot de passe non vide.
        $data->setPassword($this->passwordHasher->hashPassword($data, (string) $data->getPlainPassword()));
        $data->setPlainPassword(null);

        $user = $this->persistProcessor->process($data, $operation, $uriVariables, $context);
        // Après la persistance : le lien de vérification contient l'identifiant du compte.
        $this->emailVerifier->sendVerificationEmail($user);

        return $user;
    }
}
