<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\Chapter;
use App\Entity\ChapterUpload;
use App\Enum\UploadStatus;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<ChapterUpload>
 */
final class ChapterUploadRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, ChapterUpload::class);
    }

    public function hasActive(Chapter $chapter): bool
    {
        return $this->count(['chapter' => $chapter, 'status' => [UploadStatus::Pending, UploadStatus::Processing]]) > 0;
    }
}
