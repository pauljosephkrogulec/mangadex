<?php

declare(strict_types=1);

namespace App\Serializer;

use App\Entity\Page;
use App\Storage\MediaUrlSigner;
use Symfony\Component\Serializer\Normalizer\NormalizerAwareInterface;
use Symfony\Component\Serializer\Normalizer\NormalizerAwareTrait;
use Symfony\Component\Serializer\Normalizer\NormalizerInterface;

/**
 * Ajoute à une page les URL signées de son image (`imageUrl`) et de ses segments (`segments[].url`), issue #46.
 */
final class PageNormalizer implements NormalizerInterface, NormalizerAwareInterface
{
    use NormalizerAwareTrait;

    private const string ALREADY_CALLED = self::class.'.already_called';

    public function __construct(
        private readonly MediaUrlSigner $signer,
    ) {
    }

    /**
     * @return array<mixed>|string|int|float|bool|\ArrayObject<array-key, mixed>|null
     */
    public function normalize(mixed $data, ?string $format = null, array $context = []): array|string|int|float|bool|\ArrayObject|null
    {
        \assert($data instanceof Page);
        $normalized = $this->normalizer->normalize($data, $format, [self::ALREADY_CALLED => true] + $context);

        // Seuls JSON et JSON-LD ont les champs à la racine : HAL aussi, mais JSON:API les range dans `data`.
        if (!\is_array($normalized) || !\array_key_exists('image', $normalized)) {
            return $normalized;
        }

        $normalized['imageUrl'] = $this->signer->sign($data->getChapter(), $data->getImage());
        $normalized['segments'] = array_map(
            fn (array $segment): array => $segment + ['url' => $this->signer->sign($data->getChapter(), $segment['image'])],
            $data->getSegments(),
        );

        return $normalized;
    }

    public function supportsNormalization(mixed $data, ?string $format = null, array $context = []): bool
    {
        return $data instanceof Page && !isset($context[self::ALREADY_CALLED]);
    }

    public function getSupportedTypes(?string $format): array
    {
        // `false` : la réponse dépend du contexte, elle ne peut pas être mise en cache.
        return [Page::class => false];
    }
}
