<?php

declare(strict_types=1);

namespace App\ApiResource;

use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Post;
use App\Entity\User;
use App\RateLimiter\RateLimitKey;
use App\RateLimiter\RateLimitProvider;
use App\State\PasswordForgotProcessor;
use App\State\PasswordResetProcessor;
use Symfony\Component\Serializer\Attribute\Groups;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Mot de passe oublié (issue #41) : demander un lien par email, puis choisir un nouveau mot de passe.
 */
#[ApiResource(operations: [
    // 202 que l'adresse ait un compte ou non : la réponse ne permet pas de savoir qui est inscrit.
    new Post(
        uriTemplate: '/password/forgot',
        status: 202,
        denormalizationContext: ['groups' => ['password:forgot']],
        validationContext: ['groups' => ['password:forgot']],
        output: false,
        processor: PasswordForgotProcessor::class,
        extraProperties: [RateLimitProvider::LIMITS => [
            'password_forgot_ip' => RateLimitKey::Ip,
            'password_forgot_email' => RateLimitKey::Email,
        ]],
    ),
    new Post(
        uriTemplate: '/password/reset',
        status: 204,
        denormalizationContext: ['groups' => ['password:reset']],
        validationContext: ['groups' => ['password:reset']],
        output: false,
        processor: PasswordResetProcessor::class,
    ),
])]
final class PasswordReset
{
    /** Normalisée comme dans User::setEmail() : sinon changer la casse contournerait la limite par adresse. */
    #[Assert\NotBlank(groups: ['password:forgot'])]
    #[Assert\Email(groups: ['password:forgot'])]
    #[Assert\Length(max: 180, groups: ['password:forgot'])]
    #[Groups(['password:forgot'])]
    public string $email = '' {
        set => mb_strtolower(mb_trim($value));
    }

    /** Paramètre `token` du lien reçu par email. */
    #[Assert\NotBlank(groups: ['password:reset'])]
    #[Groups(['password:reset'])]
    public string $token = '';

    #[Assert\NotBlank(groups: ['password:reset'])]
    #[Assert\Length(min: User::PASSWORD_MIN_LENGTH, max: User::PASSWORD_MAX_LENGTH, groups: ['password:reset'])]
    #[Groups(['password:reset'])]
    public string $plainPassword = '';
}
