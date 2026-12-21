<?php

declare(strict_types=1);

namespace App\Exception;

use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

/**
 * Trop de requêtes (429), cf. App\RateLimiter\RateLimitProvider. `Retry-After` dit au client quand réessayer.
 */
final class TooManyRequestsException extends BusinessException implements HttpExceptionInterface
{
    public function __construct(
        string $detail,
        private readonly int $retryAfter,
    ) {
        parent::__construct($detail);
    }

    public function getType(): string
    {
        return '/errors/too-many-requests';
    }

    public function getTitle(): string
    {
        return 'Too many requests';
    }

    public function getStatus(): int
    {
        return 429;
    }

    public function getStatusCode(): int
    {
        return $this->getStatus();
    }

    /**
     * @return array<string, string>
     */
    public function getHeaders(): array
    {
        return ['Retry-After' => (string) $this->retryAfter];
    }
}
