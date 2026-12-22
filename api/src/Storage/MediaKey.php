<?php

declare(strict_types=1);

namespace App\Storage;

use App\Entity\Chapter;
use App\Entity\Series;

/**
 * Clés des objets dans le stockage (issue #46) : `series/<série>/<chapitre>/<empreinte de la page>/<fichier>`.
 *
 * L'empreinte plutôt que la position : une image remplacée change d'adresse, aucun cache ne sert l'ancienne.
 */
final class MediaKey
{
    private function __construct()
    {
    }

    /** Dossier d'un chapitre, avec la barre finale : `…/12/` ne doit pas englober `…/123/`. */
    public static function chapterPrefix(Chapter $chapter): string
    {
        return \sprintf('series/%s/%s/', self::id($chapter->getSeries()), self::id($chapter));
    }

    /**
     * @param string $hash SHA-256 du fichier d'origine
     * @param string $file ex. `1600.webp`
     */
    public static function page(Chapter $chapter, string $hash, string $file): string
    {
        return self::chapterPrefix($chapter).$hash.'/'.$file;
    }

    /**
     * La clé désigne-t-elle un objet de ce chapitre ? Un `..` permettrait d'en sortir.
     */
    public static function belongsTo(Chapter $chapter, string $key): bool
    {
        return str_starts_with($key, self::chapterPrefix($chapter))
            && [] === array_intersect(['', '.', '..'], explode('/', $key));
    }

    private static function id(Chapter|Series $entity): string
    {
        return $entity->getId()?->toRfc4122() ?? throw new \LogicException('L\'entité doit être enregistrée avant de stocker ses fichiers.');
    }
}
