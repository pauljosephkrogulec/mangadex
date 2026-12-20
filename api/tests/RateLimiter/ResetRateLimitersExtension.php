<?php

declare(strict_types=1);

namespace App\Tests\RateLimiter;

use PHPUnit\Event\Test\PreparationStarted;
use PHPUnit\Event\Test\PreparationStartedSubscriber;
use PHPUnit\Runner\Extension\Extension;
use PHPUnit\Runner\Extension\Facade;
use PHPUnit\Runner\Extension\ParameterCollection;
use PHPUnit\TextUI\Configuration\Configuration;
use Symfony\Component\Cache\Adapter\FilesystemAdapter;

/**
 * Remet à zéro les compteurs de requêtes avant chaque test (issue #42) : tous partagent la même IP,
 * la suite finirait par être bloquée. Le dossier est celui de `cache.rate_limiter` en env test (services.yaml).
 */
final class ResetRateLimitersExtension implements Extension
{
    public function bootstrap(Configuration $configuration, Facade $facade, ParameterCollection $parameters): void
    {
        $facade->registerSubscriber(new class implements PreparationStartedSubscriber {
            public function notify(PreparationStarted $event): void
            {
                new FilesystemAdapter(directory: __DIR__.'/../../var/rate-limiter-test')->clear();
            }
        });
    }
}
