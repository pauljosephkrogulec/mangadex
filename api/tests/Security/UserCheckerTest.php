<?php

declare(strict_types=1);

namespace App\Tests\Security;

use App\Entity\User;
use App\Security\UserChecker;
use PHPUnit\Framework\Attributes\DoesNotPerformAssertions;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Security\Core\Exception\CustomUserMessageAccountStatusException;
use Symfony\Component\Security\Core\User\InMemoryUser;

/**
 * Connexion refusée tant que l'email n'est pas vérifié (issue #36).
 */
final class UserCheckerTest extends TestCase
{
    public function testAnUnverifiedUserIsRejectedAfterAuthentication(): void
    {
        try {
            new UserChecker()->checkPostAuth(new User());
            self::fail('Un compte non vérifié ne doit pas pouvoir se connecter.');
        } catch (CustomUserMessageAccountStatusException $exception) {
            // Clé traduite dans translations/security.*.yaml.
            self::assertSame('user.not_verified', $exception->getMessageKey());
        }
    }

    #[DoesNotPerformAssertions]
    public function testAVerifiedUserIsAccepted(): void
    {
        new UserChecker()->checkPostAuth(new User()->setVerified(true));
    }

    #[DoesNotPerformAssertions]
    public function testNothingIsCheckedBeforeThePassword(): void
    {
        // Un compte non vérifié avec un mauvais mot de passe ne doit rien apprendre de son statut.
        new UserChecker()->checkPreAuth(new User());
    }

    #[DoesNotPerformAssertions]
    public function testOtherUsersAreIgnored(): void
    {
        new UserChecker()->checkPostAuth(new InMemoryUser('admin', 'admin'));
    }
}
