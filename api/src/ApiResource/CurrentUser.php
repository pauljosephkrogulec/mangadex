<?php

declare(strict_types=1);

namespace App\ApiResource;

use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Get;
use App\Security\AccessRule;
use App\State\CurrentUserProvider;

/**
 * Compte connecté. Le JWT est dans un cookie httpOnly : le front ne peut pas le lire, il demande donc
 * ici qui est connecté (401 si personne).
 *
 * Ressource distincte de User : sinon `/api/me` deviendrait l'IRI de tous les comptes, y compris
 * celui du propriétaire d'une série.
 */
#[ApiResource(operations: [
    new Get(
        uriTemplate: '/me',
        // Réponse propre à chaque visiteur : jamais gardée par un cache.
        cacheHeaders: ['public' => false, 'no_store' => true],
        security: AccessRule::USER,
        provider: CurrentUserProvider::class,
    ),
])]
final readonly class CurrentUser
{
    /**
     * @param list<string> $roles rôles attribués, sans ceux qu'ils incluent (security.yaml, role_hierarchy)
     */
    public function __construct(
        public string $username,
        public array $roles,
    ) {
    }
}
