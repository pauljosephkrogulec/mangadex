<?php

declare(strict_types=1);

namespace App\Security\Voter;

use App\Entity\Series;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\AccessDecisionManagerInterface;
use Symfony\Component\Security\Core\Authorization\Voter\Vote;
use Symfony\Component\Security\Core\Authorization\Voter\Voter;

/**
 * Droits sur une série existante (issue #38, matrice : docs/autorisations.md).
 *
 * Un uploader modifie ses séries mais ne les supprime pas : la suppression emporterait les chapitres
 * que d'autres y ont ajoutés.
 *
 * @extends Voter<string, Series>
 */
final class SeriesVoter extends Voter
{
    public const string EDIT = 'SERIES_EDIT';
    public const string DELETE = 'SERIES_DELETE';

    public function __construct(
        private readonly AccessDecisionManagerInterface $accessDecisionManager,
    ) {
    }

    protected function supports(string $attribute, mixed $subject): bool
    {
        return $subject instanceof Series && \in_array($attribute, [self::EDIT, self::DELETE], true);
    }

    protected function voteOnAttribute(string $attribute, mixed $subject, TokenInterface $token, ?Vote $vote = null): bool
    {
        if ($this->accessDecisionManager->decide($token, ['ROLE_MODERATOR'])) {
            return true;
        }

        return self::EDIT === $attribute
            && $subject->isOwnedBy($token->getUser())
            && $this->accessDecisionManager->decide($token, ['ROLE_UPLOADER']);
    }
}
