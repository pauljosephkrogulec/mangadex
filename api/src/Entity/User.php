<?php

declare(strict_types=1);

namespace App\Entity;

use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Post;
use App\Entity\Trait\Timestampable;
use App\Entity\Trait\UuidV7Id;
use App\RateLimiter\RateLimitKey;
use App\RateLimiter\RateLimitProvider;
use App\Repository\UserRepository;
use App\State\UserRegistrationProcessor;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Validator\Constraints\UniqueEntity;
use Symfony\Component\Security\Core\User\PasswordAuthenticatedUserInterface;
use Symfony\Component\Security\Core\User\UserInterface;
use Symfony\Component\Serializer\Attribute\Groups;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Compte utilisateur (issue #36). On se connecte avec le username ; l'email sert à prouver qu'une
 * vraie personne est derrière le compte : tant qu'il n'est pas vérifié, la connexion est refusée
 * (App\Security\UserChecker).
 *
 * Seule l'inscription est exposée : rôles et statut de vérification ne sont jamais écrits par le client.
 */
#[ORM\Entity(repositoryClass: UserRepository::class)]
#[ORM\Table(name: '`user`')]
#[ORM\UniqueConstraint(name: 'user_username_uniq', columns: ['username'])]
#[ORM\UniqueConstraint(name: 'user_email_uniq', columns: ['email'])]
#[ApiResource(
    operations: [
        new Post(
            uriTemplate: '/register',
            // Le mot de passe en clair n'est exigé qu'à l'inscription.
            validationContext: ['groups' => ['Default', 'user:register']],
            processor: UserRegistrationProcessor::class,
            extraProperties: [RateLimitProvider::LIMITS => ['registration' => RateLimitKey::Ip]],
        ),
    ],
    normalizationContext: ['groups' => ['common:read', 'user:read']],
    denormalizationContext: ['groups' => ['user:register']],
)]
#[UniqueEntity(fields: ['username'], message: 'user.username.taken')]
#[UniqueEntity(fields: ['email'], message: 'user.email.taken')]
class User implements UserInterface, PasswordAuthenticatedUserInterface, TimestampableInterface
{
    use Timestampable;
    use UuidV7Id;

    public const int PASSWORD_MIN_LENGTH = 8;

    /**
     * Borne haute : hasher un mot de passe de plusieurs Mo coûte cher (déni de service).
     */
    public const int PASSWORD_MAX_LENGTH = 4096;

    #[ORM\Column(length: 30)]
    #[Assert\NotBlank]
    #[Assert\Length(min: 3, max: 30)]
    #[Assert\Regex(pattern: '/^[A-Za-z0-9_]+$/', message: 'user.username.invalid')]
    #[Groups(['user:read', 'user:register', 'owner:read'])]
    private ?string $username = null;

    #[ORM\Column(length: 180)]
    #[Assert\NotBlank]
    #[Assert\Email]
    #[Assert\Length(max: 180)]
    #[Groups(['user:register'])]
    private ?string $email = null;

    /**
     * Mot de passe en clair, jamais persisté : hashé puis effacé par UserRegistrationProcessor.
     */
    #[Assert\NotBlank(groups: ['user:register'])]
    #[Assert\Length(min: self::PASSWORD_MIN_LENGTH, max: self::PASSWORD_MAX_LENGTH, groups: ['user:register'])]
    #[Groups(['user:register'])]
    private ?string $plainPassword = null;

    /**
     * Rôles en plus de ROLE_USER, toujours accordé (cf. getRoles()).
     *
     * @var list<string>
     */
    #[ORM\Column(type: Types::JSON, options: ['jsonb' => true, 'default' => '[]'])]
    private array $roles = [];

    /**
     * Hash du mot de passe, jamais le mot de passe en clair.
     */
    #[ORM\Column]
    private ?string $password = null;

    #[ORM\Column(options: ['default' => false])]
    private bool $verified = false;

    /**
     * Ne garde qu'une empreinte CRC32C du hash si l'utilisateur est sérialisé (session, cache) :
     * le vrai hash ne quitte jamais la base.
     */
    public function __serialize(): array
    {
        $data = (array) $this;
        $data["\0".self::class."\0password"] = hash('crc32c', (string) $this->password);

        return $data;
    }

    public function getUsername(): ?string
    {
        return $this->username;
    }

    public function setUsername(string $username): static
    {
        $this->username = $username;

        return $this;
    }

    public function getEmail(): ?string
    {
        return $this->email;
    }

    /**
     * Stocké en minuscules : « Paul@Mail.fr » et « paul@mail.fr » sont la même adresse, et l'index
     * unique de PostgreSQL est sensible à la casse.
     */
    public function setEmail(string $email): static
    {
        $this->email = mb_strtolower(mb_trim($email));

        return $this;
    }

    /**
     * @see UserInterface
     */
    public function getUserIdentifier(): string
    {
        // Security exige un identifiant non vide : un User sans username n'a rien à faire ici.
        if (null === $this->username || '' === $this->username) {
            throw new \LogicException('A user must have a username to be authenticated.');
        }

        return $this->username;
    }

    /**
     * @see UserInterface
     */
    public function getRoles(): array
    {
        $roles = $this->roles;
        $roles[] = 'ROLE_USER';

        return array_values(array_unique($roles));
    }

    /**
     * @param list<string> $roles
     */
    public function setRoles(array $roles): static
    {
        $this->roles = $roles;

        return $this;
    }

    /**
     * @see PasswordAuthenticatedUserInterface
     */
    public function getPassword(): ?string
    {
        return $this->password;
    }

    public function setPassword(string $password): static
    {
        $this->password = $password;

        return $this;
    }

    public function getPlainPassword(): ?string
    {
        return $this->plainPassword;
    }

    public function setPlainPassword(?string $plainPassword): static
    {
        $this->plainPassword = $plainPassword;

        return $this;
    }

    public function isVerified(): bool
    {
        return $this->verified;
    }

    public function setVerified(bool $verified): static
    {
        $this->verified = $verified;

        return $this;
    }
}
