<?php

declare(strict_types=1);

namespace App\Security;

use App\Security\Voter\ChapterVoter;
use App\Security\Voter\SeriesVoter;

/**
 * Expressions `security:` partagées par les opérations API Platform (issues #31 et #38).
 * Matrice des droits : docs/autorisations.md.
 */
final class AccessRule
{
    /** Tout compte connecté, pour agir sur lui-même (#41). */
    public const string USER = "is_granted('ROLE_USER')";

    /** Auteurs, genres et tags : vocabulaire commun du catalogue, géré par les modérateurs (et les administrateurs). */
    public const string MODERATOR = "is_granted('ROLE_MODERATOR')";

    /** Créer une série, un chapitre ou une page. */
    public const string UPLOADER = "is_granted('ROLE_UPLOADER')";

    public const string SERIES_EDIT = "is_granted('".SeriesVoter::EDIT."', object)";
    public const string SERIES_DELETE = "is_granted('".SeriesVoter::DELETE."', object)";

    public const string CHAPTER_EDIT = "is_granted('".ChapterVoter::EDIT."', object)";
    public const string CHAPTER_DELETE = "is_granted('".ChapterVoter::DELETE."', object)";

    /** Écrire une page, c'est modifier son chapitre. */
    public const string PAGE_WRITE = "is_granted('".ChapterVoter::EDIT."', object.getChapter())";

    /** Voir le propriétaire d'un contenu : lui-même et les modérateurs (#39). */
    public const string OWNER_VIEW = "is_granted('ROLE_MODERATOR') or object.isOwnedBy(user)";

    private function __construct()
    {
    }
}
