<?php

declare(strict_types=1);

namespace App\Entity\Trait;

use App\Entity\User;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Security\Core\User\UserInterface;

/**
 * Propriétaire d'un contenu. Sans groupe de sérialisation : le client ne peut ni le lire ni le choisir.
 *
 * @see \App\Entity\OwnableInterface
 */
trait Owned
{
    /** Supprimer un compte conserve ses contenus, qui n'ont alors plus de propriétaire. */
    #[ORM\ManyToOne]
    #[ORM\JoinColumn(onDelete: 'SET NULL')]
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
