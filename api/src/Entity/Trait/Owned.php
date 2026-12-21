<?php

declare(strict_types=1);

namespace App\Entity\Trait;

use ApiPlatform\Metadata\ApiProperty;
use App\Entity\User;
use App\Security\AccessRule;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Security\Core\User\UserInterface;
use Symfony\Component\Serializer\Attribute\Groups;

/**
 * Propriétaire d'un contenu. Le client ne peut pas le choisir (aucun groupe d'écriture) ; seuls le propriétaire
 * et les modérateurs le voient, pour les autres le champ est absent de la réponse (#39).
 *
 * @see \App\Entity\OwnableInterface
 */
trait Owned
{
    /** Supprimer un compte conserve ses contenus, qui n'ont alors plus de propriétaire. */
    #[ApiProperty(security: AccessRule::OWNER_VIEW)]
    #[ORM\ManyToOne]
    #[ORM\JoinColumn(onDelete: 'SET NULL')]
    #[Groups(['owner:read'])]
    private ?User $owner = null;

    public function getOwner(): ?User
    {
        return $this->owner;
    }

    public function setOwner(?User $owner): static
    {
        $this->owner = $owner;

        return $this;
    }

    public function isOwnedBy(?UserInterface $user): bool
    {
        // Le username est unique et identifie le compte pour Security. Un compte en mémoire n'est jamais propriétaire.
        return $user instanceof User && $this->owner?->getUserIdentifier() === $user->getUserIdentifier();
    }
}
