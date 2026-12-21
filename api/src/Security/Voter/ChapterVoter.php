<?php

declare(strict_types=1);

namespace App\Security\Voter;

use App\Entity\Chapter;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\AccessDecisionManagerInterface;
use Symfony\Component\Security\Core\Authorization\Voter\Vote;
use Symfony\Component\Security\Core\Authorization\Voter\Voter;

/**
 * Droits sur un chapitre existant (issue #38, matrice : docs/autorisations.md) : modérateurs, ou uploader
 * propriétaire. EDIT couvre aussi les pages du chapitre.
 *
 * La lecture des brouillons n'est pas ici : elle se filtre en SQL, dans PublishedChapterExtension.
 *
 * @extends Voter<string, Chapter>
 */
final class ChapterVoter extends Voter
{
    public const string EDIT = 'CHAPTER_EDIT';
    public const string DELETE = 'CHAPTER_DELETE';

    public function __construct(
        private readonly AccessDecisionManagerInterface $accessDecisionManager,
    ) {
    }

    protected function supports(string $attribute, mixed $subject): bool
    {
        return $subject instanceof Chapter && \in_array($attribute, [self::EDIT, self::DELETE], true);
    }

    protected function voteOnAttribute(string $attribute, mixed $subject, TokenInterface $token, ?Vote $vote = null): bool
    {
        if ($this->accessDecisionManager->decide($token, ['ROLE_MODERATOR'])) {
            return true;
        }

        return $subject->isOwnedBy($token->getUser())
            && $this->accessDecisionManager->decide($token, ['ROLE_UPLOADER']);
    }
}
