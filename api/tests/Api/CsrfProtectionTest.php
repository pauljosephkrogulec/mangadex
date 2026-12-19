<?php

declare(strict_types=1);

namespace App\Tests\Api;

use App\Factory\GenreFactory;
use App\Factory\UserFactory;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/**
 * Protection CSRF (issue #37) : un autre site ne peut pas écrire avec les cookies de l'utilisateur.
 */
final class CsrfProtectionTest extends WebTestCase
{
    use Factories;
    use ResetDatabase;

    /**
     * @return iterable<string, array{array<string, string>}>
     */
    public static function foreignRequests(): iterable
    {
        yield 'autre site' => [['HTTP_ORIGIN' => 'https://evil.example', 'HTTP_SEC_FETCH_SITE' => 'cross-site']];
        yield 'ancien navigateur, sans Sec-Fetch-Site' => [['HTTP_ORIGIN' => 'https://evil.example']];
        yield 'origine masquée (iframe sandbox)' => [['HTTP_ORIGIN' => 'null']];
        yield 'origine autorisée utilisée comme préfixe' => [['HTTP_ORIGIN' => 'http://localhost.evil.example']];
        yield 'autre site, sans Origin' => [['HTTP_SEC_FETCH_SITE' => 'cross-site']];
    }

    /**
     * @param array<string, string> $headers
     */
    #[DataProvider('foreignRequests')]
    public function testAWriteFromAnotherSiteIsRejectedDespiteValidCookies(array $headers): void
    {
        $client = $this->loggedInAdmin();

        $this->createGenre($client, $headers);

        self::assertResponseStatusCodeSame(403);
        self::assertResponseHeaderSame('Content-Type', 'application/problem+json');
        $problem = json_decode((string) $client->getResponse()->getContent(), true, flags: \JSON_THROW_ON_ERROR);
        self::assertIsArray($problem);
        self::assertSame('/errors/cross-origin-request', $problem['type']);
        self::assertSame("Cette requête vient d'un site non autorisé.", $problem['detail']);
        GenreFactory::assert()->empty();
    }

    /**
     * @return iterable<string, array{array<string, string>}>
     */
    public static function trustedRequests(): iterable
    {
        yield 'front via le rewrite Next.js' => [['HTTP_ORIGIN' => 'https://front.example', 'HTTP_SEC_FETCH_SITE' => 'same-origin']];
        yield 'même origine, sans Sec-Fetch-Site' => [['HTTP_ORIGIN' => 'https://localhost']];
        yield 'origine de CORS_ALLOW_ORIGIN' => [['HTTP_ORIGIN' => 'http://localhost:3000', 'HTTP_SEC_FETCH_SITE' => 'same-site']];
        yield 'hors navigateur' => [[]];
    }

    /**
     * @param array<string, string> $headers
     */
    #[DataProvider('trustedRequests')]
    public function testAWriteFromATrustedOriginIsAccepted(array $headers): void
    {
        $client = $this->loggedInAdmin();

        $this->createGenre($client, $headers);

        self::assertResponseStatusCodeSame(201);
    }

    /**
     * Ces routes sont traitées par le firewall : la protection doit passer avant lui.
     */
    #[DataProvider('authenticationRoutes')]
    public function testAuthenticationRoutesAreProtected(string $uri): void
    {
        $client = $this->loggedInAdmin();

        $client->request('POST', $uri, server: ['HTTP_ORIGIN' => 'https://evil.example']);

        self::assertResponseStatusCodeSame(403);
        self::assertSame([], $client->getResponse()->headers->getCookies());
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function authenticationRoutes(): iterable
    {
        yield 'login' => ['/api/login'];
        yield 'refresh' => ['/api/token/refresh'];
        yield 'logout' => ['/api/logout'];
    }

    public function testReadingFromAnotherSiteIsNotBlocked(): void
    {
        $client = self::createClient();

        $client->request('GET', '/api/genres', server: ['HTTP_ORIGIN' => 'https://evil.example', 'HTTP_SEC_FETCH_SITE' => 'cross-site']);

        self::assertResponseIsSuccessful();
    }

    private function loggedInAdmin(): KernelBrowser
    {
        $client = self::createClient(server: ['HTTPS' => 'on']);
        UserFactory::new()->verified()->admin()->create(['username' => 'guts']);
        $client->request('POST', '/api/login', server: ['CONTENT_TYPE' => 'application/json'], content: json_encode([
            'username' => 'guts',
            'password' => UserFactory::DEFAULT_PASSWORD,
        ], \JSON_THROW_ON_ERROR));
        self::assertResponseIsSuccessful();

        return $client;
    }

    /**
     * @param array<string, string> $headers
     */
    private function createGenre(KernelBrowser $client, array $headers): void
    {
        $client->request('POST', '/api/genres', server: $headers + [
            'HTTP_ACCEPT' => 'application/ld+json',
            'HTTP_ACCEPT_LANGUAGE' => 'fr',
            'CONTENT_TYPE' => 'application/ld+json',
        ], content: '{"name":"Dark fantasy"}');
    }
}
