<?php

declare(strict_types=1);

namespace App\Entity;

use ApiPlatform\Metadata\ApiProperty;
use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Get;
use ApiPlatform\Metadata\Link;
use ApiPlatform\Metadata\Post;
use ApiPlatform\OpenApi\Model\Operation;
use ApiPlatform\OpenApi\Model\RequestBody;
use App\Entity\Trait\Timestampable;
use App\Entity\Trait\UuidV7Id;
use App\Enum\UploadStatus;
use App\RateLimiter\RateLimitKey;
use App\RateLimiter\RateLimitProvider;
use App\Repository\ChapterUploadRepository;
use App\Security\AccessRule;
use App\State\ChapterUploadProcessor;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Serializer\Attribute\Groups;

/**
 * Envoi des fichiers d'un chapitre (issue #44). Les originaux attendent dans le stockage, sous `uploads/<id>/`.
 */
#[ORM\Entity(repositoryClass: ChapterUploadRepository::class)]
#[ApiResource(
    operations: [
        new Get(
            // État qui change sans cesse, réservé à ceux qui gèrent le chapitre.
            cacheHeaders: ['public' => false, 'no_store' => true],
            security: AccessRule::PAGE_WRITE,
        ),
        // 202 : les fichiers sont reçus, les pages viendront après leur traitement.
        new Post(
            uriTemplate: '/chapters/{chapterId}/uploads',
            inputFormats: ['multipart' => ['multipart/form-data']],
            uriVariables: ['chapterId' => new Link(toProperty: 'chapter', fromClass: Chapter::class)],
            status: 202,
            openapi: new Operation(
                summary: 'Envoie les pages d\'un chapitre.',
                description: 'Une archive ZIP/CBZ, ou des images dans l\'ordre de lecture.',
                requestBody: new RequestBody(content: new \ArrayObject(['multipart/form-data' => ['schema' => [
                    'type' => 'object',
                    'required' => ['files[]'],
                    'properties' => ['files[]' => ['type' => 'array', 'items' => ['type' => 'string', 'format' => 'binary']]],
                ]]])),
            ),
            security: AccessRule::UPLOADER,
            read: false,
            // Le processor lit les fichiers dans la requête et les valide.
            deserialize: false,
            validate: false,
            processor: ChapterUploadProcessor::class,
            extraProperties: [RateLimitProvider::LIMITS => ['chapter_upload' => RateLimitKey::User]],
        ),
    ],
    normalizationContext: ['groups' => ['common:read', 'timestamps:read', 'upload:read']],
)]
class ChapterUpload implements TimestampableInterface
{
    use Timestampable;
    use UuidV7Id;

    #[ORM\Column(length: 16, enumType: UploadStatus::class)]
    #[Groups(['upload:read'])]
    private UploadStatus $status = UploadStatus::Pending;

    /**
     * Clés des originaux dans le stockage : une archive, ou les images dans l'ordre de lecture.
     *
     * @var list<string>
     */
    #[ORM\Column(type: Types::JSON, options: ['jsonb' => true])]
    private array $files = [];

    public function __construct(
        #[ApiProperty(readableLink: false, writableLink: false)]
        #[ORM\ManyToOne]
        #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
        #[Groups(['upload:read'])]
        private Chapter $chapter,
    ) {
    }

    public function getChapter(): Chapter
    {
        return $this->chapter;
    }

    public function getStatus(): UploadStatus
    {
        return $this->status;
    }

    /**
     * @return list<string>
     */
    public function getFiles(): array
    {
        return $this->files;
    }

    /**
     * @param list<string> $files
     */
    public function setFiles(array $files): static
    {
        $this->files = $files;

        return $this;
    }

    /** Dossier des originaux dans le stockage. L'identifiant n'existe qu'après le `persist()`. */
    public function getDirectory(): string
    {
        return 'uploads/'.($this->getId()?->toRfc4122() ?? throw new \LogicException('L\'envoi doit être enregistré avant de stocker ses fichiers.'));
    }
}
