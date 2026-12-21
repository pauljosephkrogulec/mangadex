<?php

declare(strict_types=1);

namespace App\Entity;

use Symfony\Component\Security\Core\User\UserInterface;

/**
 * Contenu rattaché au compte qui l'a créé (issue #38), renseigné par App\Doctrine\EventListener\OwnerListener.
 * Implémentation par défaut : trait App\Entity\Trait\Owned.
 */
interface OwnableInterface
{
    /**
     * Null si le contenu n'a pas de propriétaire connu : antérieur à #38, importé, ou compte supprimé.
     */
    public function getOwner(): ?User;

    public function setOwner(?User $owner): static;

    public function isOwnedBy(?UserInterface $user): bool;
}
