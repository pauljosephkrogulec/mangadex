<?php

declare(strict_types=1);

namespace App\Doctrine\Extension;

use ApiPlatform\Doctrine\Orm\Extension\QueryCollectionExtensionInterface;
use ApiPlatform\Doctrine\Orm\Extension\QueryItemExtensionInterface;
use ApiPlatform\Doctrine\Orm\Util\QueryNameGeneratorInterface;
use ApiPlatform\Metadata\Operation;
use App\Entity\Chapter;
use App\Entity\Page;
use App\Entity\User;
use App\Enum\ChapterStatus;
use Doctrine\ORM\QueryBuilder;
use Symfony\Bridge\Doctrine\Types\UuidType;
use Symfony\Bundle\SecurityBundle\Security;

/**
 * Brouillons et chapitres programmés, ainsi que leurs pages, ne sont visibles que des modérateurs et de
 * l'uploader propriétaire (issues #31 et #38) : ailleurs, ils répondent 404 comme s'ils n'existaient pas.
 * En SQL plutôt que dans un Voter : filtrer une liste déjà chargée fausserait la pagination et le total.
 */
final readonly class PublishedChapterExtension implements QueryCollectionExtensionInterface, QueryItemExtensionInterface
{
    public function __construct(
        private Security $security,
    ) {
    }

    public function applyToCollection(QueryBuilder $queryBuilder, QueryNameGeneratorInterface $queryNameGenerator, string $resourceClass, ?Operation $operation = null, array $context = []): void
    {
        $this->onlyPublished($queryBuilder, $queryNameGenerator, $resourceClass);
    }

    public function applyToItem(QueryBuilder $queryBuilder, QueryNameGeneratorInterface $queryNameGenerator, string $resourceClass, array $identifiers, ?Operation $operation = null, array $context = []): void
    {
        $this->onlyPublished($queryBuilder, $queryNameGenerator, $resourceClass);
    }

    private function onlyPublished(QueryBuilder $queryBuilder, QueryNameGeneratorInterface $queryNameGenerator, string $resourceClass): void
    {
        if (!\in_array($resourceClass, [Chapter::class, Page::class], true) || $this->security->isGranted('ROLE_MODERATOR')) {
            return;
        }

        $alias = $queryBuilder->getRootAliases()[0];
        if (Page::class === $resourceClass) {
            $chapterAlias = $queryNameGenerator->generateJoinAlias('chapter');
            $queryBuilder->innerJoin(\sprintf('%s.chapter', $alias), $chapterAlias);
            $alias = $chapterAlias;
        }

        $status = $queryNameGenerator->generateParameterName('status');
        $visible = \sprintf('%s.status = :%s', $alias, $status);
        $queryBuilder->setParameter($status, ChapterStatus::Published);

        $user = $this->security->getUser();
        if ($user instanceof User && $this->security->isGranted('ROLE_UPLOADER')) {
            $owner = $queryNameGenerator->generateParameterName('owner');
            $visible .= \sprintf(' OR %s.owner = :%s', $alias, $owner);
            $queryBuilder->setParameter($owner, $user->getId(), UuidType::NAME);
        }

        // andWhere() met la condition entre parenthèses : le OR ne contourne pas les autres filtres.
        $queryBuilder->andWhere($visible);
    }
}
