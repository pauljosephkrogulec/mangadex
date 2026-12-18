<?php

declare(strict_types=1);

namespace App\Tests\Entity;

use App\Entity\User;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Règles portées par l'entité User (issue #36), sans base de données.
 */
final class UserTest extends TestCase
{
    use ValidatesWithoutDatabase;

    public function testANewUserIsNotVerifiedAndHasRoleUser(): void
    {
        $user = new User();

        self::assertFalse($user->isVerified());
        self::assertSame(['ROLE_USER'], $user->getRoles());
    }

    public function testRoleUserIsNotDuplicated(): void
    {
        $user = new User()->setRoles(['ROLE_ADMIN', 'ROLE_USER']);

        self::assertSame(['ROLE_ADMIN', 'ROLE_USER'], $user->getRoles());
    }

    public function testEmailIsTrimmedAndLowercased(): void
    {
        $user = new User()->setEmail('  Paul@Example.COM ');

        self::assertSame('paul@example.com', $user->getEmail());
    }

    public function testTheUsernameIsTheIdentifier(): void
    {
        self::assertSame('guts', new User()->setUsername('guts')->getUserIdentifier());
    }

    public function testAUserWithoutUsernameCannotBeIdentified(): void
    {
        $this->expectException(\LogicException::class);

        new User()->getUserIdentifier();
    }

    public function testTheSerializedFormDoesNotContainThePasswordHash(): void
    {
        $user = new User()->setUsername('guts')->setPassword('$2y$04$secret-hash');

        self::assertStringNotContainsString('secret-hash', serialize($user));
    }

    public function testAValidRegistrationHasNoViolation(): void
    {
        self::assertCount(0, $this->validator()->validate($this->registration(), groups: ['Default', 'user:register']));
    }

    /**
     * @return iterable<string, array{'username'|'email'|'plainPassword', ?string}>
     */
    public static function invalidRegistrations(): iterable
    {
        yield 'username vide' => ['username', ''];
        yield 'username trop court' => ['username', 'ab'];
        yield 'username trop long' => ['username', str_repeat('a', 31)];
        yield 'username avec espace' => ['username', 'gu ts'];
        yield 'username avec accent' => ['username', 'gütz'];
        yield 'email vide' => ['email', ''];
        yield 'email invalide' => ['email', 'pas-un-email'];
        yield 'mot de passe absent' => ['plainPassword', null];
        yield 'mot de passe trop court' => ['plainPassword', '1234567'];
        yield 'mot de passe trop long' => ['plainPassword', str_repeat('a', User::PASSWORD_MAX_LENGTH + 1)];
    }

    #[DataProvider('invalidRegistrations')]
    public function testAnInvalidRegistrationIsRejected(string $field, ?string $value): void
    {
        $user = $this->registration();
        match ($field) {
            'username' => $user->setUsername((string) $value),
            'email' => $user->setEmail((string) $value),
            'plainPassword' => $user->setPlainPassword($value),
            default => throw new \LogicException(\sprintf('Champ inconnu : %s.', $field)),
        };

        $violations = $this->validator()->validate($user, groups: ['Default', 'user:register']);

        self::assertGreaterThan(0, \count($violations));
        foreach ($violations as $violation) {
            self::assertSame($field, $violation->getPropertyPath());
        }
    }

    public function testThePlainPasswordIsOnlyRequiredAtRegistration(): void
    {
        $user = $this->registration()->setPlainPassword(null);

        self::assertCount(0, $this->validator()->validate($user));
    }

    private function registration(): User
    {
        return new User()
            ->setUsername('guts_1989')
            ->setEmail('guts@example.com')
            ->setPlainPassword('dragonslayer');
    }
}
