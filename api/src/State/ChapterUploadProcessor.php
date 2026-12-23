<?php

declare(strict_types=1);

namespace App\State;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use ApiPlatform\Validator\Exception\ValidationException;
use App\Entity\Chapter;
use App\Entity\ChapterUpload;
use App\Enum\ChapterStatus;
use App\Exception\PayloadTooLargeException;
use App\Exception\ResourceNotFoundException;
use App\Repository\ChapterRepository;
use App\Security\Voter\ChapterVoter;
use App\Upload\ChapterFiles;
use App\Upload\ChapterUploader;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;
use Symfony\Component\Validator\Validator\ValidatorInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Reçoit les fichiers d'un chapitre (issue #44), champ `files[]` d'un formulaire multipart.
 *
 * @implements ProcessorInterface<mixed, ChapterUpload>
 */
final readonly class ChapterUploadProcessor implements ProcessorInterface
{
    public function __construct(
        private ChapterRepository $chapters,
        private ChapterUploader $uploader,
        private Security $security,
        private ValidatorInterface $validator,
        private TranslatorInterface $translator,
    ) {
    }

    public function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): ChapterUpload
    {
        $request = $context['request'] ?? null;
        \assert($request instanceof Request);

        $chapter = $this->editableChapter($uriVariables['chapterId'] ?? null);

        $files = new ChapterFiles($this->files($request));
        $violations = $this->validator->validate($files);
        if (\count($violations) > 0) {
            throw new ValidationException($violations);
        }

        return $this->uploader->upload($chapter, $files);
    }

    private function editableChapter(mixed $id): Chapter
    {
        $chapter = $this->chapters->find($id);
        $editable = $chapter instanceof Chapter && $this->security->isGranted(ChapterVoter::EDIT, $chapter);

        // Comme en lecture (PublishedChapterExtension) : le brouillon d'un autre répond 404, sans révéler qu'il existe.
        if (!$chapter instanceof Chapter || (!$editable && ChapterStatus::Published !== $chapter->getStatus())) {
            throw new ResourceNotFoundException($this->translator->trans('chapter_not_found', domain: 'uploads'));
        }
        if (!$editable) {
            throw new AccessDeniedException();
        }

        return $chapter;
    }

    /**
     * @return list<UploadedFile>
     */
    private function files(Request $request): array
    {
        $files = $request->files->all()['files'] ?? [];
        $files = \is_array($files) ? $files : [$files];

        // Au-delà de post_max_size, PHP ne transmet ni fichier ni erreur : on le dit au client.
        $maxBytes = ini_parse_quantity((string) \ini_get('post_max_size'));
        if ([] === $files && $maxBytes > 0 && (int) $request->headers->get('Content-Length') > $maxBytes) {
            throw new PayloadTooLargeException($this->translator->trans('too_large', domain: 'uploads'));
        }

        return array_values(array_filter($files, static fn (mixed $file): bool => $file instanceof UploadedFile));
    }
}
