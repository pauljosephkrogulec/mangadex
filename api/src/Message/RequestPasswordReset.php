<?php

declare(strict_types=1);

namespace App\Message;

/**
 * « Mot de passe oublié » pour cette adresse, qu'elle corresponde ou non à un compte (issue #41).
 */
final readonly class RequestPasswordReset
{
    public function __construct(
        public string $email,
        /** Le worker n'a pas de requête : la langue de l'email voyage avec le message. */
        public string $locale,
    ) {
    }
}
