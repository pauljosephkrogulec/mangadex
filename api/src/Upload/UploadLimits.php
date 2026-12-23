<?php

declare(strict_types=1);

namespace App\Upload;

/**
 * Limites d'un envoi (issue #44). PHP doit accepter davantage : frankenphp/conf.d/10-app.ini.
 */
final class UploadLimits
{
    /** Images d'un chapitre, envoyées une à une ou dans une archive. */
    public const int MAX_IMAGES = 300;
    public const int MAX_IMAGE_BYTES = 20_000_000;
    public const int MAX_ARCHIVE_BYTES = 250_000_000;

    /** Type réel du fichier (contenu, pas extension) → extension de stockage. */
    public const array IMAGE_TYPES = [
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'image/webp' => 'webp',
        'image/avif' => 'avif',
    ];

    /** Un CBZ est un ZIP renommé. */
    public const array ARCHIVE_TYPES = ['application/zip', 'application/x-zip-compressed', 'application/vnd.comicbook+zip'];

    private function __construct()
    {
    }
}
