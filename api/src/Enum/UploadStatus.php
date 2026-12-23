<?php

declare(strict_types=1);

namespace App\Enum;

/**
 * Avancement d'un envoi de fichiers : en attente, en traitement, puis terminé ou en échec.
 */
enum UploadStatus: string
{
    case Pending = 'pending';
    case Processing = 'processing';
    case Completed = 'completed';
    case Failed = 'failed';
}
