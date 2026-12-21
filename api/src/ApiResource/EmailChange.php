<?php

declare(strict_types=1);

namespace App\ApiResource;

use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Post;
use App\Entity\User;
use App\RateLimiter\RateLimitKey;
use App\RateLimiter\RateLimitProvider;
use App\Security\AccessRule;
use App\State\EmailChangeConfirmProcessor;
use App\State\EmailChangeRequestProcessor;
use Symfony\Bridge\Doctrine\Validator\Constraints\UniqueEntity;
use Symfony\Component\Security\Core\Validator\Constraints\UserPassword;
use Symfony\Component\Serializer\Attribute\Groups;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Changement d'email (issue #41). L'adresse du compte ne change qu'une fois la nouvelle confirmée :
 * une faute de frappe ne fait pas perdre le compte.
 */
#[ApiResource(operations: [
    new Post(
        uriTemplate: '/me/email',
        status: 202,
        denormalizationContext: ['groups' => ['email:request']],
        security: AccessRule::USER,
        validationContext: ['groups' => ['email:request']],
        output: false,
        processor: EmailChangeRequestProcessor::class,
        extraProperties: [RateLimitProvider::LIMITS => ['email_change' => RateLimitKey::User]],
    ),
    // Connexion exigée : si la nouvelle adresse est celle d'un inconnu (faute de frappe), le lien
    // qu'il reçoit ne lui permet pas de s'approprier le compte.
    new Post(
        uriTemplate: '/me/email/confirm',
        status: 204,
        denormalizationContext: ['groups' => ['email:confirm']],
        security: AccessRule::USER,
        validationContext: ['groups' => ['email:confirm']],
        output: false,
        processor: EmailChangeConfirmProcessor::class,
    ),
])]
#[UniqueEntity(fields: ['email'], message: 'user.email.taken', entityClass: User::class, groups: ['email:request'])]
final class EmailChange
{
    /** Normalisée comme dans User::setEmail(), sinon l'unicité serait contrôlée sur une autre valeur. */
    #[Assert\NotBlank(groups: ['email:request'])]
    #[Assert\Email(groups: ['email:request'])]
    #[Assert\Length(max: 180, groups: ['email:request'])]
    #[Groups(['email:request'])]
    public string $email = '' {
        set => mb_strtolower(mb_trim($value));
    }

    /** Une session volée ne suffit pas pour prendre le contrôle du compte. */
    #[UserPassword(groups: ['email:request'])]
    #[Groups(['email:request'])]
    public string $currentPassword = '';

    /** Paramètre `token` du lien reçu par email. */
    #[Assert\NotBlank(groups: ['email:confirm'])]
    #[Groups(['email:confirm'])]
    public string $token = '';
}
