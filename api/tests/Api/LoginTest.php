<?php

declare(strict_types=1);

namespace App\Tests\Api;

use App\Factory\UserFactory;
use Lexik\Bundle\JWTAuthenticationBundle\Encoder\JWTEncoderInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Clock\DatePoint;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/**
 * Connexion par JWT (issue #37) : POST /api/login, puis cookie httpOnly ou en-tête `Authorization: Bearer`.
 */
final class LoginTest extends WebTestCase
{
    use Factories;
    use ResetDatabase;

    public function testTokensAreOnlyGivenInHttpOnlyCookies(): void
    {
        $client = self::createHttpsClient();
        UserFactory::new()->verified()->create(['username' => 'guts']);

        $this->login($client, 'guts', UserFactory::DEFAULT_PASSWORD);

        self::assertResponseStatusCodeSame(204);
        self::assertSame('', $client->getResponse()->getContent());

        $cookies = [];
        foreach ($client->getResponse()->headers->getCookies() as $cookie) {
            self::assertTrue($cookie->isHttpOnly());
            self::assertTrue($cookie->isSecure());
            $cookies[$cookie->getName()] = [$cookie->getSameSite(), $cookie->getPath()];
        }
        ksort($cookies);
        self::assertSame(['BEARER' => ['lax', '/'], 'refresh_token' => ['strict', '/api']], $cookies);
    }

    public function testValidCredentialsReturnAToken(): void
    {
        $client = self::createHttpsClient();
        UserFactory::new()->verified()->create(['username' => 'guts']);

        $token = $this->token($client, 'guts');

        $payload = self::getContainer()->get(JWTEncoderInterface::class)->decode($token);
        self::assertSame('guts', $payload['username']);
        self::assertSame(['ROLE_USER'], $payload['roles']);
        self::assertGreaterThan($payload['iat'], $payload['exp']);
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function invalidCredentials(): iterable
    {
        yield 'mauvais mot de passe' => ['guts', 'wrong-password'];
        yield 'compte inconnu' => ['griffith', UserFactory::DEFAULT_PASSWORD];
    }

    /**
     * Même message dans les deux cas : la réponse ne révèle pas si le compte existe.
     */
    #[DataProvider('invalidCredentials')]
    public function testInvalidCredentialsAreRejected(string $username, string $password): void
    {
        $client = self::createHttpsClient();
        UserFactory::new()->verified()->create(['username' => 'guts']);

        $data = $this->login($client, $username, $password);

        self::assertResponseStatusCodeSame(401);
        self::assertSame(['code' => 401, 'message' => 'Identifiants invalides.'], $data);
    }

    public function testAnUnverifiedAccountGetsNoToken(): void
    {
        $client = self::createHttpsClient();
        UserFactory::createOne(['username' => 'guts']);

        $data = $this->login($client, 'guts', UserFactory::DEFAULT_PASSWORD);

        self::assertResponseStatusCodeSame(401);
        self::assertSame(['code' => 401, 'message' => 'Confirme ton adresse email avant de te connecter.'], $data);
    }

    public function testAnAdminTokenGivesAccessToAProtectedOperation(): void
    {
        $client = self::createHttpsClient();
        UserFactory::new()->verified()->admin()->create(['username' => 'guts']);

        $this->createGenre($client, $this->token($client, 'guts'));

        self::assertResponseStatusCodeSame(201);
    }

    public function testTheCookieAloneAuthenticates(): void
    {
        $client = self::createHttpsClient();
        UserFactory::new()->verified()->admin()->create(['username' => 'guts']);
        $this->login($client, 'guts', UserFactory::DEFAULT_PASSWORD);

        $this->createGenre($client);

        self::assertResponseStatusCodeSame(201);
    }

    public function testAReaderTokenIsAuthenticatedButForbidden(): void
    {
        $client = self::createHttpsClient();
        UserFactory::new()->verified()->create(['username' => 'guts']);

        $this->createGenre($client, $this->token($client, 'guts'));

        self::assertResponseStatusCodeSame(403);
    }

    public function testAnInvalidTokenIsRejected(): void
    {
        $client = self::createHttpsClient();

        $this->createGenre($client, 'not-a-jwt');

        self::assertResponseStatusCodeSame(401);
    }

    public function testAnExpiredTokenIsRejected(): void
    {
        $client = self::createHttpsClient();
        UserFactory::new()->verified()->admin()->create(['username' => 'guts']);
        $token = self::getContainer()->get(JWTEncoderInterface::class)->encode([
            'username' => 'guts',
            'iat' => new DatePoint('-2 hours')->getTimestamp(),
            'exp' => new DatePoint('-1 hour')->getTimestamp(),
        ]);

        $this->createGenre($client, $token);

        self::assertResponseStatusCodeSame(401);
    }

    /**
     * @return array<mixed>
     */
    private function login(KernelBrowser $client, string $username, string $password): array
    {
        $client->request('POST', '/api/login', server: [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_ACCEPT_LANGUAGE' => 'fr',
        ], content: json_encode(['username' => $username, 'password' => $password], \JSON_THROW_ON_ERROR));

        $content = (string) $client->getResponse()->getContent();
        if ('' === $content) {
            return [];
        }

        $data = json_decode($content, true, flags: \JSON_THROW_ON_ERROR);
        self::assertIsArray($data);

        return $data;
    }

    /**
     * Connecte puis vide les cookies : le token ne peut plus être transmis que par l'en-tête.
     */
    private function token(KernelBrowser $client, string $username): string
    {
        $this->login($client, $username, UserFactory::DEFAULT_PASSWORD);

        self::assertResponseIsSuccessful();
        $cookie = $client->getCookieJar()->get('BEARER');
        self::assertNotNull($cookie);
        $client->getCookieJar()->clear();

        return $cookie->getValue();
    }

    /**
     * Les cookies sont `Secure` : le client de test ne les renvoie qu'en HTTPS.
     */
    private static function createHttpsClient(): KernelBrowser
    {
        return self::createClient(server: ['HTTPS' => 'on']);
    }

    /**
     * Opération réservée aux administrateurs.
     */
    private function createGenre(KernelBrowser $client, ?string $token = null): void
    {
        $server = ['HTTP_ACCEPT' => 'application/ld+json', 'CONTENT_TYPE' => 'application/ld+json'];
        if (null !== $token) {
            $server['HTTP_AUTHORIZATION'] = 'Bearer '.$token;
        }

        $client->request('POST', '/api/genres', server: $server, content: '{"name":"Dark fantasy"}');
    }
}
