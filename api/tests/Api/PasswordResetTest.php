<?php

declare(strict_types=1);

namespace App\Tests\Api;

use App\Entity\RefreshToken;
use App\Entity\User;
use App\Factory\UserFactory;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/**
 * Mot de passe oublié (issue #41) : POST /api/password/forgot puis /api/password/reset.
 */
final class PasswordResetTest extends WebTestCase
{
    use AccountLinkHelpers;
    use ApiTestHelpers;
    use ClockSensitiveTrait;
    use Factories;
    use ResetDatabase;

    private const string NEW_PASSWORD = 'berserker-armor';

    public function testTheLinkSetsANewPassword(): void
    {
        $client = self::createClient();
        $this->createUser();

        $this->reset($client, $this->askForToken($client));

        self::assertResponseStatusCodeSame(204);
        $this->assertPassword(self::NEW_PASSWORD);
    }

    public function testTheAnswerIsTheSameForAnUnknownAddress(): void
    {
        $client = self::createClient();
        $this->createUser();

        $this->forgot($client, 'guts@example.com');
        self::assertResponseStatusCodeSame(202);
        self::assertEmailCount(1);
        $known = $client->getResponse()->getContent();

        $this->forgot($client, 'griffith@example.com');
        self::assertResponseStatusCodeSame(202);
        self::assertEmailCount(0);
        self::assertSame($known, $client->getResponse()->getContent());
    }

    public function testTheAddressIsFoundWhateverItsCase(): void
    {
        $client = self::createClient();
        $this->createUser();

        $this->forgot($client, 'GUTS@Example.com');

        self::assertEmailCount(1);
    }

    public function testTheEmailIsInTheLanguageOfTheRequest(): void
    {
        $client = self::createClient();
        $this->createUser();

        $this->request($client, 'POST', '/api/password/forgot', ['email' => 'guts@example.com'], language: 'en');

        self::assertEmailHeaderSame($this->emailTo('guts@example.com'), 'Subject', 'Reset your password');
    }

    /**
     * Sinon un attaquant ferait envoyer à sa victime un lien vers son propre site.
     */
    public function testTheLinkIgnoresTheHostOfTheRequest(): void
    {
        $client = self::createClient(server: ['HTTP_HOST' => 'evil.example']);
        $this->createUser();

        $this->forgot($client, 'guts@example.com');

        self::assertEmailTextBodyNotContains($this->emailTo('guts@example.com'), 'evil.example');
    }

    public function testTheLinkWorksOnlyOnce(): void
    {
        $client = self::createClient();
        $this->createUser();
        $token = $this->askForToken($client);
        $this->reset($client, $token);

        $this->assertTokenIsRejected($client, $token, self::NEW_PASSWORD);
    }

    public function testAnExpiredLinkIsRejected(): void
    {
        self::mockTime('2026-12-01 10:00:00');
        $client = self::createClient();
        $this->createUser();
        $token = $this->askForToken($client);

        self::mockTime('2026-12-01 11:00:01');

        $this->assertTokenIsRejected($client, $token);
    }

    public function testATamperedTokenIsRejected(): void
    {
        $client = self::createClient();
        $this->createUser();
        $other = UserFactory::createOne(['username' => 'griffith']);
        $query = (string) base64_decode(strtr($this->askForToken($client), '-_', '+/'), true);
        $forged = preg_replace('/id=[^&]+/', 'id='.$other->getId(), $query);

        $this->assertTokenIsRejected($client, mb_rtrim(strtr(base64_encode((string) $forged), '+/', '-_'), '='));
        $this->assertTokenIsRejected($client, 'not-a-token');
    }

    public function testAnEmailChangeTokenIsRejected(): void
    {
        $client = self::createClient();
        $this->createUser('guts');
        $this->request($client, 'POST', '/api/me/email', ['email' => 'new@example.com', 'currentPassword' => 'guts'], 'guts');

        $this->assertTokenIsRejected($client, $this->tokenSentTo('new@example.com', 'change-email'), 'guts');
    }

    public function testEverySessionIsRevoked(): void
    {
        $client = self::createClient(server: ['HTTPS' => 'on']);
        $this->createUser();
        $client->request('POST', '/api/login', server: ['CONTENT_TYPE' => 'application/json'], content: json_encode([
            'username' => 'guts',
            'password' => UserFactory::DEFAULT_PASSWORD,
        ], \JSON_THROW_ON_ERROR));
        self::assertResponseIsSuccessful();
        self::assertSame(1, $this->sessionCount());

        $this->reset($client, $this->askForToken($client));

        self::assertSame(0, $this->sessionCount());
        $client->request('POST', '/api/token/refresh');
        self::assertResponseStatusCodeSame(401);
    }

    /**
     * Le lien prouve l'accès à la boîte mail, autant que celui de l'inscription.
     */
    public function testItVerifiesTheAddress(): void
    {
        $client = self::createClient();
        UserFactory::createOne(['username' => 'guts', 'email' => 'guts@example.com']);

        $this->reset($client, $this->askForToken($client));

        self::assertTrue($this->user()->isVerified());
    }

    public function testATooShortPasswordIsRejected(): void
    {
        $client = self::createClient();
        $this->createUser();

        $data = $this->request($client, 'POST', '/api/password/reset', [
            'token' => $this->askForToken($client),
            'plainPassword' => 'short',
        ]);

        self::assertResponseStatusCodeSame(422);
        self::assertSame('plainPassword', self::firstOf($data, 'violations')['propertyPath']);
        $this->assertPassword(UserFactory::DEFAULT_PASSWORD);
    }

    private function createUser(string $password = UserFactory::DEFAULT_PASSWORD): User
    {
        return UserFactory::new()->verified()->create([
            'username' => 'guts',
            'email' => 'guts@example.com',
            'plainPassword' => $password,
        ]);
    }

    private function forgot(KernelBrowser $client, string $email): void
    {
        $this->request($client, 'POST', '/api/password/forgot', ['email' => $email]);
    }

    private function askForToken(KernelBrowser $client): string
    {
        $this->forgot($client, 'guts@example.com');

        return $this->tokenSentTo('guts@example.com', 'reset-password');
    }

    /**
     * @return array<mixed>
     */
    private function reset(KernelBrowser $client, string $token, string $password = self::NEW_PASSWORD): array
    {
        return $this->request($client, 'POST', '/api/password/reset', ['token' => $token, 'plainPassword' => $password]);
    }

    private function assertTokenIsRejected(KernelBrowser $client, string $token, string $currentPassword = UserFactory::DEFAULT_PASSWORD): void
    {
        $data = $this->reset($client, $token, 'another-password');

        self::assertResponseStatusCodeSame(422);
        self::assertSame('Ce lien est invalide, a expiré ou a déjà été utilisé.', $data['detail']);
        $this->assertPassword($currentPassword);
    }

    private function assertPassword(string $password): void
    {
        self::assertTrue(self::getContainer()->get(UserPasswordHasherInterface::class)->isPasswordValid($this->user(), $password));
    }

    private function sessionCount(): int
    {
        return self::getContainer()->get(EntityManagerInterface::class)->getRepository(RefreshToken::class)->count();
    }
}
