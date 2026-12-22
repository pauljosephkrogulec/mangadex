<?php

declare(strict_types=1);

namespace App\Factory;

use App\Entity\ChapterUpload;
use Zenstruck\Foundry\Persistence\PersistentObjectFactory;

/**
 * Fabrique Foundry (fixtures et tests). Dev/test uniquement : Foundry n'est pas installé en prod.
 *
 * @extends PersistentObjectFactory<ChapterUpload>
 */
final class ChapterUploadFactory extends PersistentObjectFactory
{
    public static function class(): string
    {
        return ChapterUpload::class;
    }

    /**
     * @return array<string, mixed>
     */
    protected function defaults(): array
    {
        return ['chapter' => ChapterFactory::new()->draft()];
    }
}
