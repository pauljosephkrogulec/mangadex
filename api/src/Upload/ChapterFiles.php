<?php

declare(strict_types=1);

namespace App\Upload;

use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Component\Validator\Context\ExecutionContextInterface;

/**
 * Fichiers envoyés pour un chapitre (issue #44) : une seule archive ZIP/CBZ, ou des images dans l'ordre de lecture.
 *
 * Le type vient du contenu du fichier : l'extension et le `Content-Type` sont choisis par le client.
 */
final readonly class ChapterFiles
{
    /**
     * @param list<UploadedFile> $files
     */
    public function __construct(
        #[Assert\Count(min: 1, max: UploadLimits::MAX_IMAGES, minMessage: 'upload.files.required', maxMessage: 'upload.files.too_many')]
        public array $files,
    ) {
    }

    public function isArchive(): bool
    {
        return 1 === \count($this->files) && self::isZip($this->files[0]);
    }

    #[Assert\Callback]
    public function validateFiles(ExecutionContextInterface $context): void
    {
        if (\count($this->files) > UploadLimits::MAX_IMAGES) {
            return;
        }

        foreach ($this->files as $index => $file) {
            $path = \sprintf('files[%d]', $index);
            $archive = $file->isValid() && self::isZip($file);
            if ($archive && \count($this->files) > 1) {
                $context->buildViolation('upload.archive.alone')->atPath($path)->addViolation();
                continue;
            }

            // Assert\File signale aussi les échecs d'envoi (fichier tronqué, trop gros pour PHP).
            $context->getValidator()->inContext($context)->atPath($path)->validate($file, $archive
                ? new Assert\File(maxSize: UploadLimits::MAX_ARCHIVE_BYTES)
                : new Assert\File(
                    maxSize: UploadLimits::MAX_IMAGE_BYTES,
                    mimeTypes: array_keys(UploadLimits::IMAGE_TYPES),
                    mimeTypesMessage: 'upload.file.type',
                ));
        }
    }

    private static function isZip(UploadedFile $file): bool
    {
        return \in_array($file->getMimeType(), UploadLimits::ARCHIVE_TYPES, true);
    }
}
