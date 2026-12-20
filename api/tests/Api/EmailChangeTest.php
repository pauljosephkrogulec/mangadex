<?php

declare(strict_types=1);

namespace App\Tests\Api;

use App\Factory\UserFactory;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/**
 * Changement d'email (issue #41) : POST /api/me/email puis /api/me/email/confirm.
 */
final class EmailChangeTest extends WebTestCase
{
    use AccountLinkHelpers;
    use ApiTestHelpers;
    use ClockSensitiveTrait;
    use Factories;
    use ResetDatabase;

    public function testTheAddressChangesOnlyOnceConfirmed(): void
    {
        $client = self::createClient();
        $this->createUser('guts');

        $token = $this->askForToken($client, 'New@Example.com');
        self::assertResponseStatusCodeSame(202);
        self::assertSame('guts@example.com', $this->user()->getEmail());

        $this->confirm($client, $token);
        self::assertResponseStatusCodeSame(204);
        self::assertSame('new@example.com', $this->user()->getEmail());
        self::assertTrue($this->user()->isVerified());
    }

    public function testTheCurrentAddressIsWarned(): void
    {
        $client = self::createClient();
        $this->createUser('guts');

        $this->askForToken($client);

        self::assertEmailCount(2);
        $notice = $this->emailTo('guts@example.com');
        self::assertEmailTextBodyContains($notice, 'new@example.com');
        // Le lien de confirmation ne part qu'à la nouvelle adresse.
        self::assertEmailTextBodyNotContains($notice, 'token=');
    }

    public function testAWrongPasswordIsRejected(): void
    {
        $client = self::createClient();
        $this->createUser('guts');

        $data = $this->request($client, 'POST', '/api/me/email', ['email' => 'new@example.com', 'currentPassword' => 'wrong'], 'guts');

        self::assertResponseStatusCodeSame(422);
        self::assertSame('currentPassword', self::firstOf($data, 'violations')['propertyPath']);
        self::assertEmailCount(0);
    }

    public function testATakenAddressIsRejectedWhateverItsCase(): void
    {
        $client = self::createClient();
        $this->createUser('guts');
        $this->createUser('griffith');

        $data = $this->request($client, 'POST', '/api/me/email', ['email' => 'GRIFFITH@example.com', 'currentPassword' => 'guts'], 'guts');

        self::assertResponseStatusCodeSame(422);
        self::assertSame('email', self::firstOf($data, 'violations')['propertyPath']);
        self::assertEmailCount(0);
    }

    public function testAnAddressTakenSinceTheRequestIsAConflict(): void
    {
        $client = self::createClient();
        $this->createUser('guts');
        $token = $this->askForToken($client);
        UserFactory::createOne(['email' => 'new@example.com']);

        $data = $this->confirm($client, $token);

        self::assertResponseStatusCodeSame(409);
        self::assertSame('Cette adresse email est déjà utilisée.', $data['detail']);
        self::assertSame('guts@example.com', $this->user()->getEmail());
    }

    public function testAnotherAccountCannotConfirm(): void
    {
        $client = self::createClient();
        $this->createUser('guts');
        $this->createUser('griffith');
        $token = $this->askForToken($client);

        $this->assertTokenIsRejected($client, $token, 'griffith');
    }

    public function testTheLinkWorksOnlyOnce(): void
    {
        $client = self::createClient();
        $this->createUser('guts');
        $token = $this->askForToken($client);
        $this->confirm($client, $token);

        $this->assertTokenIsRejected($client, $token, email: 'new@example.com');
    }

    public function testAnExpiredLinkIsRejected(): void
    {
        self::mockTime('2026-12-01 10:00:00');
        $client = self::createClient();
        $this->createUser('guts');
        $token = $this->askForToken($client);

        self::mockTime('2026-12-01 11:00:01');

        $this->assertTokenIsRejected($client, $token);
    }

    public function testANewPasswordCancelsTheRequest(): void
    {
        $client = self::createClient();
        $this->createUser('guts');
        $token = $this->askForToken($client);
        $user = $this->user();
        // Re-hashé : même mot de passe, donc le compte de test peut toujours se connecter.
        $user->setPassword(password_hash('guts', \PASSWORD_BCRYPT, ['cost' => 4]));
        self::getContainer()->get(EntityManagerInterface::class)->flush();

        $this->assertTokenIsRejected($client, $token);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function operations(): iterable
    {
        yield 'demande' => ['/api/me/email'];
        yield 'confirmation' => ['/api/me/email/confirm'];
    }

    #[DataProvider('operations')]
    public function testLoginIsRequired(string $uri): void
    {
        $this->request(self::createClient(), 'POST', $uri, []);

        self::assertResponseStatusCodeSame(401);
    }

    /**
     * Le mot de passe est le username : convention d'ApiTestHelpers::request().
     */
    private function createUser(string $username): void
    {
        UserFactory::new()->verified()->create([
            'username' => $username,
            'email' => $username.'@example.com',
            'plainPassword' => $username,
        ]);
    }

    private function askForToken(KernelBrowser $client, string $email = 'new@example.com'): string
    {
        $this->request($client, 'POST', '/api/me/email', ['email' => $email, 'currentPassword' => 'guts'], 'guts');

        return $this->tokenSentTo(mb_strtolower($email), 'change-email');
    }

    /**
     * @return array<mixed>
     */
    private function confirm(KernelBrowser $client, string $token, string $as = 'guts'): array
    {
        return $this->request($client, 'POST', '/api/me/email/confirm', ['token' => $token], $as);
    }

    private function assertTokenIsRejected(KernelBrowser $client, string $token, string $as = 'guts', string $email = 'guts@example.com'): void
    {
        $data = $this->confirm($client, $token, $as);

        self::assertResponseStatusCodeSame(422);
        self::assertSame('Ce lien est invalide, a expiré ou a déjà été utilisé.', $data['detail']);
        self::assertSame($email, $this->user()->getEmail());
    }
}
