<?php

declare(strict_types=1);

namespace App\Factory;

use App\Entity\User;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Zenstruck\Foundry\Persistence\PersistentObjectFactory;

/**
 * Fabrique Foundry (fixtures et tests). Dev/test uniquement : Foundry n'est pas installé en prod.
 *
 * Passer `plainPassword` pour choisir le mot de passe : il est hashé comme à l'inscription.
 *
 * @extends PersistentObjectFactory<User>
 */
final class UserFactory extends PersistentObjectFactory
{
    public const string DEFAULT_PASSWORD = 'password';

    public function __construct(
        private readonly UserPasswordHasherInterface $passwordHasher,
    ) {
        parent::__construct();
    }

    public static function class(): string
    {
        return User::class;
    }

    /**
     * Compte dont l'email est confirmé : il peut se connecter.
     */
    public function verified(): self
    {
        return $this->with(['verified' => true]);
    }

    public function uploader(): self
    {
        return $this->with(['roles' => ['ROLE_UPLOADER']]);
    }

    public function moderator(): self
    {
        return $this->with(['roles' => ['ROLE_MODERATOR']]);
    }

    public function admin(): self
    {
        return $this->with(['roles' => ['ROLE_ADMIN']]);
    }

    /**
     * @return array<string, mixed>
     */
    protected function defaults(): array
    {
        return [
            'username' => self::faker()->unique()->regexify('[a-z]{8}'),
            'email' => self::faker()->unique()->safeEmail(),
            'plainPassword' => self::DEFAULT_PASSWORD,
        ];
    }

    #[\Override]
    protected function initialize(): static
    {
        return $this->afterInstantiate(function (User $user): void {
            $user->setPassword($this->passwordHasher->hashPassword($user, (string) $user->getPlainPassword()));
            $user->setPlainPassword(null);
        });
    }
}
