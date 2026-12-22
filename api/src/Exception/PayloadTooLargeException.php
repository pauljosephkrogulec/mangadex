<?php

declare(strict_types=1);

namespace App\Exception;

/**
 * Requête plus grosse que `post_max_size` (413) : PHP l'a vidée avant de la transmettre.
 */
final class PayloadTooLargeException extends BusinessException
{
    public function getType(): string
    {
        return '/errors/payload-too-large';
    }

    public function getTitle(): string
    {
        return 'Payload too large';
    }

    public function getStatus(): int
    {
        return 413;
    }
}
