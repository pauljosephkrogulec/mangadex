<?php

declare(strict_types=1);

namespace App\Tests\Api;

use App\Entity\RefreshToken;
use App\Entity\User;
use App\Factory\UserFactory;
use Doctrine\ORM\EntityManagerInterface;
use Gesdinet\JWTRefreshTokenBundle\Generator\RefreshTokenGeneratorInterface;
use Gesdinet\JWTRefreshTokenBundle\Model\RefreshTokenManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\BrowserKit\Cookie;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/**
 * Renouvellement du JWT et déconnexion (issue #37) : POST /api/token/refresh et /api/logout.
 */
final class RefreshTokenTest extends WebTestCase
{
    use Factories;
    use ResetDatabase;

    public function testARefreshTokenGivesANewJwtAndANewRefreshToken(): void
    {
        $client = self::createHttpsClient();
        UserFactory::new()->verified()->create(['username' => 'guts']);
        $refreshToken = $this->login($client);

        $this->refresh($client, $refreshToken);

        self::assertResponseStatusCodeSame(204);
        self::assertNotSame($refreshToken, $this->refreshCookie($client));

        // Le nouveau cookie JWT authentifie : 403 (pas administrateur), et non 401.
        $client->request('POST', '/api/genres', server: [
            'HTTP_ACCEPT' => 'application/ld+json',
            'CONTENT_TYPE' => 'application/ld+json',
        ], content: '{"name":"Dark fantasy"}');
        self::assertResponseStatusCodeSame(403);
    }

    public function testReplayingASpentTokenRevokesTheWholeSession(): void
    {
        $client = self::createHttpsClient();
        UserFactory::new()->verified()->create(['username' => 'guts']);
        $spent = $this->login($client);
        $this->refresh($client, $spent);
        $current = $this->refreshCookie($client);

        $this->assertRefreshIsRejected($client, $spent);
        $this->assertRefreshIsRejected($client, $current);
    }

    public function testReplayingASpentTokenKeepsOtherSessions(): void
    {
        $client = self::createHttpsClient();
        UserFactory::new()->verified()->create(['username' => 'guts']);
        $phone = $this->login($client);
        $spent = $this->login($client);
        $this->refresh($client, $spent);
        $this->assertRefreshIsRejected($client, $spent);

        $this->refresh($client, $phone);

        self::assertResponseIsSuccessful();
    }

    public function testAnUnknownTokenIsRejected(): void
    {
        $this->assertRefreshIsRejected(self::createHttpsClient(), 'unknown');
    }

    public function testAMissingTokenIsRejected(): void
    {
        $client = self::createHttpsClient();

        $client->request('POST', '/api/token/refresh');

        self::assertResponseStatusCodeSame(401);
    }

    public function testAnExpiredTokenIsRejected(): void
    {
        $client = self::createHttpsClient();
        $user = UserFactory::new()->verified()->create(['username' => 'guts']);
        $token = self::getContainer()->get(RefreshTokenGeneratorInterface::class)->createForUserWithTtl($user, -60);
        $plainToken = (string) $token->getRefreshToken();
        self::getContainer()->get(RefreshTokenManagerInterface::class)->save($token);

        $this->assertRefreshIsRejected($client, $plainToken);
    }

    public function testAnAccountNoLongerVerifiedCannotRefresh(): void
    {
        $client = self::createHttpsClient();
        UserFactory::new()->verified()->create(['username' => 'guts']);
        $refreshToken = $this->login($client);

        $entityManager = self::getContainer()->get(EntityManagerInterface::class);
        $user = $entityManager->getRepository(User::class)->findOneBy(['username' => 'guts']);
        self::assertInstanceOf(User::class, $user);
        $user->setVerified(false);
        $entityManager->flush();

        $this->assertRefreshIsRejected($client, $refreshToken);
    }

    public function testLogoutRevokesTheRefreshTokenAndClearsTheCookies(): void
    {
        $client = self::createHttpsClient();
        UserFactory::new()->verified()->create(['username' => 'guts']);
        $refreshToken = $this->login($client);

        $client->request('POST', '/api/logout');

        self::assertResponseIsSuccessful();
        self::assertNull($client->getCookieJar()->get('BEARER'));
        self::assertNull($client->getCookieJar()->get('refresh_token', '/api'));
        $this->assertRefreshIsRejected($client, $refreshToken);
    }

    public function testLogoutWorksOnceTheJwtHasExpired(): void
    {
        $client = self::createHttpsClient();
        UserFactory::new()->verified()->create(['username' => 'guts']);
        $refreshToken = $this->login($client);
        $client->getCookieJar()->expire('BEARER');

        $client->request('POST', '/api/logout');

        self::assertResponseIsSuccessful();
        $this->assertRefreshIsRejected($client, $refreshToken);
    }

    public function testOnlyAHashOfTheTokenIsStored(): void
    {
        $client = self::createHttpsClient();
        UserFactory::new()->verified()->create(['username' => 'guts']);
        $refreshToken = $this->login($client);

        $stored = self::getContainer()->get(EntityManagerInterface::class)->getRepository(RefreshToken::class)->findAll();

        self::assertCount(1, $stored);
        self::assertStringNotContainsString($refreshToken, (string) $stored[0]->getRefreshToken());
        // Une copie de la base ne doit pas permettre de se connecter.
        $this->assertRefreshIsRejected($client, (string) $stored[0]->getRefreshToken());
    }

    private function login(KernelBrowser $client): string
    {
        $client->getCookieJar()->clear();
        $client->request('POST', '/api/login', server: ['CONTENT_TYPE' => 'application/json'], content: json_encode([
            'username' => 'guts',
            'password' => UserFactory::DEFAULT_PASSWORD,
        ], \JSON_THROW_ON_ERROR));

        self::assertResponseIsSuccessful();

        return $this->refreshCookie($client);
    }

    /**
     * Ne garde que le cookie donné : le JWT du login n'intervient pas.
     */
    private function refresh(KernelBrowser $client, string $refreshToken): void
    {
        $client->getCookieJar()->clear();
        $client->getCookieJar()->set(new Cookie('refresh_token', $refreshToken, path: '/api', secure: true));

        $client->request('POST', '/api/token/refresh');
    }

    private function refreshCookie(KernelBrowser $client): string
    {
        foreach ($client->getResponse()->headers->getCookies() as $cookie) {
            if ('refresh_token' === $cookie->getName()) {
                return (string) $cookie->getValue();
            }
        }

        self::fail('Cookie refresh_token absent de la réponse.');
    }

    private function assertRefreshIsRejected(KernelBrowser $client, string $refreshToken): void
    {
        $this->refresh($client, $refreshToken);

        self::assertResponseStatusCodeSame(401);
        self::assertSame([], $client->getResponse()->headers->getCookies());
    }

    /**
     * Les cookies sont `Secure` : le client de test ne les renvoie qu'en HTTPS.
     */
    private static function createHttpsClient(): KernelBrowser
    {
        return self::createClient(server: ['HTTPS' => 'on']);
    }
}
