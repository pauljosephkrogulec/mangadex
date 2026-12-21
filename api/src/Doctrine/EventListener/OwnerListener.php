<?php

declare(strict_types=1);

namespace App\Doctrine\EventListener;

use App\Entity\OwnableInterface;
use App\Entity\User;
use Doctrine\Bundle\DoctrineBundle\Attribute\AsDoctrineListener;
use Doctrine\ORM\Event\PrePersistEventArgs;
use Doctrine\ORM\Events;
use Symfony\Bundle\SecurityBundle\Security;

/**
 * Rattache un contenu créé au compte connecté (issue #38). Hors requête authentifiée (console, imports),
 * le contenu reste sans propriétaire ; un propriétaire fourni explicitement est conservé.
 */
#[AsDoctrineListener(event: Events::prePersist)]
final readonly class OwnerListener
{
    public function __construct(
        private Security $security,
    ) {
    }

    public function prePersist(PrePersistEventArgs $args): void
    {
        $entity = $args->getObject();
        if (!$entity instanceof OwnableInterface || $entity->getOwner() instanceof User) {
            return;
        }

        $user = $this->security->getUser();
        if ($user instanceof User) {
            $entity->setOwner($user);
        }
    }
}
