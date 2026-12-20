<?php

declare(strict_types=1);

namespace App\RateLimiter;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProviderInterface;
use App\ApiResource\PasswordReset;
use App\Exception\TooManyRequestsException;
use Psr\Clock\ClockInterface;
use Psr\Container\ContainerInterface;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\DependencyInjection\Attribute\AsDecorator;
use Symfony\Component\DependencyInjection\Attribute\AutowireLocator;
use Symfony\Component\HttpFoundation\IpUtils;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Applique les limites déclarées par une opération (issue #42) :
 * `extraProperties: [RateLimitProvider::LIMITS => ['registration' => RateLimitKey::Ip]]`.
 *
 * Placé juste après la lecture du corps de la requête : l'accès est déjà contrôlé, et la validation n'a
 * pas commencé. Les requêtes invalides comptent donc aussi, dont les mots de passe faux de /me/email.
 *
 * @implements ProviderInterface<object>
 */
#[AsDecorator('api_platform.state_provider.deserialize')]
final readonly class RateLimitProvider implements ProviderInterface
{
    public const string LIMITS = 'rate_limits';

    /**
     * @param ProviderInterface<object> $decorated
     */
    public function __construct(
        private ProviderInterface $decorated,
        #[AutowireLocator('rate_limiter', indexAttribute: 'name')]
        private ContainerInterface $limiters,
        private Security $security,
        private ClockInterface $clock,
        private TranslatorInterface $translator,
    ) {
    }

    public function provide(Operation $operation, array $uriVariables = [], array $context = []): object|array|null
    {
        $data = $this->decorated->provide($operation, $uriVariables, $context);

        $request = $context['request'] ?? null;
        $limits = $operation->getExtraProperties()[self::LIMITS] ?? [];
        if (!$request instanceof Request || !\is_array($limits)) {
            return $data;
        }

        foreach ($limits as $name => $by) {
            \assert(\is_string($name) && $by instanceof RateLimitKey);
            $key = $this->key($by, $request, $data);
            if (null !== $key) {
                $this->consume($name, $key);
            }
        }

        return $data;
    }

    /**
     * @return string|null null : la limite ne concerne pas cette requête
     */
    private function key(RateLimitKey $by, Request $request, mixed $data): ?string
    {
        return match ($by) {
            RateLimitKey::Ip => $this->ip($request),
            RateLimitKey::IpWhenSearching => $request->query->has('name') ? $this->ip($request) : null,
            // Adresse vide : refusée ensuite par la validation.
            RateLimitKey::Email => $data instanceof PasswordReset && '' !== $data->email ? $data->email : null,
            RateLimitKey::User => $this->security->getUser()?->getUserIdentifier(),
        };
    }

    /**
     * En IPv6, un abonné dispose de tout un bloc /64 : on compte le bloc, sinon changer d'adresse suffirait.
     */
    private function ip(Request $request): string
    {
        return IpUtils::anonymize((string) $request->getClientIp(), 0, 8);
    }

    private function consume(string $name, string $key): void
    {
        $factory = $this->limiters->get($name);
        \assert($factory instanceof RateLimiterFactoryInterface);

        $limit = $factory->create($key)->consume();
        if ($limit->isAccepted()) {
            return;
        }

        $retryAfter = $limit->getRetryAfter()->getTimestamp() - $this->clock->now()->getTimestamp();

        throw new TooManyRequestsException($this->translator->trans('rate_limit.exceeded', domain: 'security'), max(1, $retryAfter));
    }
}
