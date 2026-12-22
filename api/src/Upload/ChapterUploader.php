<?php

declare(strict_types=1);

namespace App\Upload;

use App\Entity\Chapter;
use App\Entity\ChapterUpload;
use App\Exception\ConflictException;
use App\Repository\ChapterUploadRepository;
use Doctrine\ORM\EntityManagerInterface;
use League\Flysystem\FilesystemOperator;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Met les fichiers reçus dans le stockage objet (issue #44) : le worker qui les traite n'a pas accès
 * au disque du serveur web.
 */
final readonly class ChapterUploader
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private ChapterUploadRepository $uploads,
        private FilesystemOperator $mediaStorage,
        private TranslatorInterface $translator,
    ) {
    }

    /**
     * @param ChapterFiles $files déjà validés
     */
    public function upload(Chapter $chapter, ChapterFiles $files): ChapterUpload
    {
        if ($this->uploads->hasActive($chapter)) {
            throw new ConflictException($this->translator->trans('already_active', domain: 'uploads'));
        }

        $upload = new ChapterUpload($chapter);
        $this->entityManager->persist($upload);

        try {
            $upload->setFiles($this->store($upload, $files));
            $this->entityManager->flush();
        } catch (\Throwable $exception) {
            // Sans ligne en base, plus rien ne mènerait à ces fichiers.
            $this->mediaStorage->deleteDirectory($upload->getDirectory());

            throw $exception;
        }

        return $upload;
    }

    /**
     * Le nom donné par le client n'est jamais repris : la position suffit, et garde l'ordre de lecture.
     *
     * @return list<string>
     */
    private function store(ChapterUpload $upload, ChapterFiles $files): array
    {
        $keys = [];
        foreach ($files->files as $index => $file) {
            $name = $files->isArchive()
                ? 'archive.zip'
                : \sprintf('%04d.%s', $index + 1, UploadLimits::IMAGE_TYPES[$file->getMimeType() ?? ''] ?? throw new \LogicException('Fichier non validé.'));
            $key = $upload->getDirectory().'/'.$name;

            $stream = fopen($file->getPathname(), 'r');
            if (false === $stream) {
                throw new \RuntimeException('Fichier reçu illisible.');
            }
            try {
                $this->mediaStorage->writeStream($key, $stream);
            } finally {
                if (\is_resource($stream)) {
                    fclose($stream);
                }
            }
            $keys[] = $key;
        }

        return $keys;
    }
}
