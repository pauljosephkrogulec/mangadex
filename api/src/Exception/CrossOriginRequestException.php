<?php

declare(strict_types=1);

namespace App\Exception;

/**
 * Écriture envoyée par le navigateur depuis un autre site (403), cf. App\Security\CrossOriginRequestListener.
 */
final class CrossOriginRequestException extends BusinessException
{
    public function getType(): string
    {
        return '/errors/cross-origin-request';
    }

    public function getTitle(): string
    {
        return 'Cross-origin request';
    }

    public function getStatus(): int
    {
        return 403;
    }
}
