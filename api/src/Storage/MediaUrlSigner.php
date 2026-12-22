<?php

declare(strict_types=1);

namespace App\Storage;

use App\Entity\Chapter;
use League\Flysystem\FilesystemOperator;
use Symfony\Component\Clock\ClockInterface;

/**
 * URL signées des images (issue #46) : le bucket est privé, chaque lien expire. L'API ne les donne
 * qu'avec une page que le visiteur a le droit de lire.
 */
final readonly class MediaUrlSigner
{
    private const string LIFETIME = '+1 hour';

    public function __construct(
        private FilesystemOperator $mediaStorage,
        private ClockInterface $clock,
    ) {
    }

    /**
     * @return string|null null si la clé sort du dossier du chapitre : le client peut écrire `Page::$image`,
     *                     et obtiendrait sinon un lien vers n'importe quel objet du bucket
     */
    public function sign(Chapter $chapter, string $key): ?string
    {
        return MediaKey::belongsTo($chapter, $key)
            ? $this->mediaStorage->temporaryUrl($key, $this->clock->now()->modify(self::LIFETIME))
            : null;
    }
}
