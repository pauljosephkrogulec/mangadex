<?php

declare(strict_types=1);

namespace App\RateLimiter;

/**
 * Ce que compte une limite (issue #42).
 */
enum RateLimitKey
{
    case Ip;

    /** Par IP, mais seulement si la liste est filtrée par `name`. */
    case IpWhenSearching;

    /** Adresse email envoyée dans la requête, qu'elle ait un compte ou non. */
    case Email;

    /** Compte connecté. */
    case User;
}
