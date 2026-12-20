<?php

declare(strict_types=1);

namespace App\Tests\Security;

use App\Entity\Chapter;
use App\Entity\Series;
use App\Entity\User;
use App\Security\Voter\ChapterVoter;
use App\Security\Voter\SeriesVoter;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Security\Core\Authentication\Token\UsernamePasswordToken;
use Symfony\Component\Security\Core\Authorization\AccessDecisionManagerInterface;

/**
 * Matrice de docs/autorisations.md (issue #38), avec la vraie hiérarchie de rôles et sans base de données.
 */
final class CatalogVotersTest extends KernelTestCase
{
    /**
     * @return iterable<string, array{string, string, bool, bool}> rôle, droit, accordé au propriétaire, accordé aux autres
     */
    public static function matrix(): iterable
    {
        foreach ([SeriesVoter::EDIT, SeriesVoter::DELETE, ChapterVoter::EDIT, ChapterVoter::DELETE] as $attribute) {
            // Un uploader rétrogradé en simple lecteur perd ses droits, même sur ses contenus.
            yield 'lecteur, '.$attribute => ['ROLE_USER', $attribute, false, false];
            yield 'uploader, '.$attribute => ['ROLE_UPLOADER', $attribute, SeriesVoter::DELETE !== $attribute, false];
            yield 'modérateur, '.$attribute => ['ROLE_MODERATOR', $attribute, true, true];
            yield 'administrateur, '.$attribute => ['ROLE_ADMIN', $attribute, true, true];
        }
    }

    #[DataProvider('matrix')]
    public function testMatrix(string $role, string $attribute, bool $grantedToOwner, bool $grantedToOthers): void
    {
        $user = new User()->setUsername('alice')->setRoles([$role]);
        $other = new User()->setUsername('bob');

        self::assertSame($grantedToOwner, $this->isGranted($user, $attribute, $user), 'Son contenu');
        self::assertSame($grantedToOthers, $this->isGranted($user, $attribute, $other), "Le contenu d'un autre");
        self::assertSame($grantedToOthers, $this->isGranted($user, $attribute, null), 'Un contenu sans propriétaire');
    }

    private function isGranted(User $user, string $attribute, ?User $owner): bool
    {
        $series = new Series('Berserk')->setOwner($owner);
        $subject = str_starts_with($attribute, 'SERIES_') ? $series : new Chapter($series, '1', 'fr')->setOwner($owner);

        return self::getContainer()->get(AccessDecisionManagerInterface::class)
            ->decide(new UsernamePasswordToken($user, 'main', $user->getRoles()), [$attribute], $subject);
    }
}
