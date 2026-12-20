<?php

declare(strict_types=1);

namespace App\Tests\Api;

use App\Factory\UserFactory;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/**
 * Limites de requêtes (issue #42) : config/packages/rate_limiter.yaml et `login_throttling`.
 */
final class RateLimitTest extends WebTestCase
{
    use ApiTestHelpers;
    use Factories;
    use ResetDatabase;

    public function testLoginIsBlockedAfterFiveFailures(): void
    {
        $client = self::createClient(server: ['HTTPS' => 'on']);
        $this->createUser('guts');
        for ($i = 0; $i < 5; ++$i) {
            $this->login($client, 'guts', 'wrong-password');
            self::assertResponseStatusCodeSame(401);
        }

        // Même le bon mot de passe est refusé : sinon la limite ne protégerait pas contre la recherche.
        $this->login($client, 'guts', 'guts');

        self::assertResponseStatusCodeSame(429);
        self::assertResponseHeaderSame('Retry-After', '60');
        self::assertSame(
            ['code' => 429, 'message' => 'Plusieurs tentatives de connexion ont échoué, veuillez réessayer dans 1 minute.'],
            json_decode((string) $client->getResponse()->getContent(), true, flags: \JSON_THROW_ON_ERROR),
        );
    }

    public function testALoginLimitDoesNotBlockAnotherAccount(): void
    {
        $client = self::createClient(server: ['HTTPS' => 'on']);
        $this->createUser('griffith');
        for ($i = 0; $i < 6; ++$i) {
            $this->login($client, 'guts', 'wrong-password');
        }
        self::assertResponseStatusCodeSame(429);

        $this->login($client, 'griffith', 'griffith');

        self::assertResponseIsSuccessful();
    }

    public function testRegistrationIsLimitedByIp(): void
    {
        $client = self::createClient();
        for ($i = 0; $i < 20; ++$i) {
            // Invalides, donc sans créer de compte : elles comptent aussi.
            $this->request($client, 'POST', '/api/register', []);
            self::assertResponseStatusCodeSame(422);
        }

        $this->assertIsLimited($client, $this->request($client, 'POST', '/api/register', []));

        $client->setServerParameter('REMOTE_ADDR', '203.0.113.7');
        $this->request($client, 'POST', '/api/register', []);
        self::assertResponseStatusCodeSame(422);
    }

    /**
     * Un abonné IPv6 dispose d'un bloc /64 entier.
     */
    public function testIpv6AddressesOfTheSameBlockShareALimit(): void
    {
        $client = self::createClient();
        for ($i = 1; $i <= 20; ++$i) {
            $client->setServerParameter('REMOTE_ADDR', '2001:db8:1:2::'.$i);
            $this->request($client, 'POST', '/api/register', []);
            self::assertResponseStatusCodeSame(422);
        }

        $client->setServerParameter('REMOTE_ADDR', '2001:db8:1:2::ffff');
        $this->assertIsLimited($client, $this->request($client, 'POST', '/api/register', []));

        $client->setServerParameter('REMOTE_ADDR', '2001:db8:1:3::1');
        $this->request($client, 'POST', '/api/register', []);
        self::assertResponseStatusCodeSame(422);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function addresses(): iterable
    {
        yield 'avec un compte' => ['guts@example.com'];
        // Limitée pareil : le 429 ne révèle pas qui est inscrit.
        yield 'sans compte' => ['nobody@example.com'];
    }

    #[DataProvider('addresses')]
    public function testPasswordResetsAreLimitedByAddressWhateverTheIpAndTheCase(string $email): void
    {
        $client = self::createClient();
        $this->createUser('guts');
        for ($i = 1; $i <= 3; ++$i) {
            $client->setServerParameter('REMOTE_ADDR', '203.0.113.'.$i);
            $this->request($client, 'POST', '/api/password/forgot', ['email' => $email]);
            self::assertResponseStatusCodeSame(202);
        }

        $this->assertIsLimited($client, $this->request($client, 'POST', '/api/password/forgot', ['email' => mb_strtoupper($email)]));
        self::assertEmailCount(0);

        $this->request($client, 'POST', '/api/password/forgot', ['email' => 'other@example.com']);
        self::assertResponseStatusCodeSame(202);
    }

    public function testPasswordResetsAreLimitedByIp(): void
    {
        $client = self::createClient();
        for ($i = 0; $i < 20; ++$i) {
            $this->request($client, 'POST', '/api/password/forgot', ['email' => 'user'.$i.'@example.com']);
            self::assertResponseStatusCodeSame(202);
        }

        $this->assertIsLimited($client, $this->request($client, 'POST', '/api/password/forgot', ['email' => 'last@example.com']));
    }

    public function testEmailChangesAreLimitedByAccount(): void
    {
        $client = self::createClient();
        $this->createUser('guts');
        $this->createUser('griffith');
        $wrong = ['email' => 'new@example.com', 'currentPassword' => 'wrong'];
        for ($i = 0; $i < 5; ++$i) {
            $this->request($client, 'POST', '/api/me/email', $wrong, 'guts');
            self::assertResponseStatusCodeSame(422);
        }

        $this->assertIsLimited($client, $this->request($client, 'POST', '/api/me/email', ['currentPassword' => 'guts'] + $wrong, 'guts'));

        $this->request($client, 'POST', '/api/me/email', $wrong, 'griffith');
        self::assertResponseStatusCodeSame(422);
    }

    /**
     * Une seule limite pour les trois listes ; les lire sans filtre reste libre.
     */
    public function testSearchesAreLimitedButNotPlainLists(): void
    {
        $client = self::createClient();
        for ($i = 0; $i < 60; ++$i) {
            $this->request($client, 'GET', ['/api/authors', '/api/genres', '/api/tags'][$i % 3].'?name=a');
            self::assertResponseIsSuccessful();
        }

        $this->assertIsLimited($client, $this->request($client, 'GET', '/api/genres?name=a'));

        $this->request($client, 'GET', '/api/genres');
        self::assertResponseIsSuccessful();
    }

    /**
     * @param array<mixed> $problem
     */
    private function assertIsLimited(KernelBrowser $client, array $problem): void
    {
        self::assertResponseStatusCodeSame(429);
        self::assertSame('Trop de requêtes. Réessaie un peu plus tard.', $problem['detail']);
        self::assertGreaterThan(0, (int) $client->getResponse()->headers->get('Retry-After'));
    }

    private function login(KernelBrowser $client, string $username, string $password): void
    {
        $client->request('POST', '/api/login', server: [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_ACCEPT_LANGUAGE' => 'fr',
        ], content: json_encode(['username' => $username, 'password' => $password], \JSON_THROW_ON_ERROR));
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
}
