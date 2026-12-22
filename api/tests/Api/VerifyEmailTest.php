<?php

declare(strict_types=1);

namespace App\Tests\Api;

use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Symfony\Component\Mime\Email;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/**
 * Vérification de l'email par lien signé (issue #36).
 */
final class VerifyEmailTest extends WebTestCase
{
    use ApiTestHelpers;
    use ClockSensitiveTrait;
    use Factories;
    use ResetDatabase;

    public function testRegistrationSendsAVerificationEmail(): void
    {
        $client = self::createClient();

        $this->register($client);

        self::assertResponseStatusCodeSame(201);
        self::assertEmailCount(1);
        $email = self::getMailerMessage();
        self::assertInstanceOf(Email::class, $email);
        self::assertEmailAddressContains($email, 'To', 'guts@example.com');
        self::assertEmailHeaderSame($email, 'Subject', 'Confirme ton adresse email');
        self::assertEmailTextBodyContains($email, 'Bonjour guts');
    }

    public function testTheLinkVerifiesTheAccountWhichCanThenLogIn(): void
    {
        $client = self::createClient();
        $this->register($client);
        $link = $this->verificationLink();

        $client->request('GET', $link);

        self::assertResponseStatusCodeSame(204);
        self::assertTrue($this->user()->isVerified());

        // Authentifié mais pas modérateur : 403, et non plus 401.
        $client->request('POST', '/api/genres', server: [
            'HTTP_ACCEPT' => 'application/ld+json',
            'CONTENT_TYPE' => 'application/ld+json',
            'PHP_AUTH_USER' => 'guts',
            'PHP_AUTH_PW' => 'dragonslayer',
        ], content: '{"name":"Seinen"}');
        self::assertResponseStatusCodeSame(403);
    }

    public function testOpeningTheLinkTwiceIsHarmless(): void
    {
        $client = self::createClient();
        $this->register($client);
        $link = $this->verificationLink();

        $client->request('GET', $link);
        $client->request('GET', $link);

        self::assertResponseStatusCodeSame(204);
        self::assertTrue($this->user()->isVerified());
    }

    /**
     * @return iterable<string, array{callable(string): string}>
     */
    public static function tamperedLinks(): iterable
    {
        yield 'sans signature' => [static fn (string $link): string => (string) preg_replace('/&?_hash=[^&]+/', '', $link)];
        yield 'signature modifiée' => [static fn (string $link): string => (string) preg_replace('/_hash=[^&]+/', '_hash=forged', $link)];
        yield 'expiration repoussée' => [static fn (string $link): string => (string) preg_replace('/_expiration=\d+/', '_expiration=9999999999', $link)];
        yield 'autre compte' => [static fn (string $link): string => (string) preg_replace('/id=[^&]+/', 'id=0198d7a4-0000-7000-8000-000000000000', $link)];
    }

    /**
     * @param callable(string): string $tamper
     */
    #[DataProvider('tamperedLinks')]
    public function testATamperedLinkIsRejected(callable $tamper): void
    {
        $client = self::createClient();
        $this->register($client);
        $link = $tamper($this->verificationLink());

        $this->assertLinkIsRejected($client, $link);
    }

    public function testAnExpiredLinkIsRejected(): void
    {
        self::mockTime('2026-12-01 10:00:00');
        $client = self::createClient();
        $this->register($client);
        $link = $this->verificationLink();

        self::mockTime('2026-12-02 10:00:01');

        $this->assertLinkIsRejected($client, $link);
    }

    public function testALinkForAPreviousEmailIsRejected(): void
    {
        $client = self::createClient();
        $this->register($client);
        $link = $this->verificationLink();

        $this->user()->setEmail('new-address@example.com');
        self::getContainer()->get(EntityManagerInterface::class)->flush();

        $this->assertLinkIsRejected($client, $link);
    }

    private function register(KernelBrowser $client): void
    {
        $this->request($client, 'POST', '/api/register', [
            'username' => 'guts',
            'email' => 'guts@example.com',
            'plainPassword' => 'dragonslayer',
        ]);
    }

    private function assertLinkIsRejected(KernelBrowser $client, string $link): void
    {
        $client->request('GET', $link, server: ['HTTP_ACCEPT_LANGUAGE' => 'fr']);

        self::assertResponseStatusCodeSame(422);
        self::assertResponseHeaderSame('Content-Type', 'application/problem+json');
        $problem = json_decode((string) $client->getResponse()->getContent(), true, flags: \JSON_THROW_ON_ERROR);
        self::assertIsArray($problem);
        self::assertSame('Ce lien de confirmation est invalide ou a expiré.', $problem['detail']);
        self::assertFalse($this->user()->isVerified());
    }

    /**
     * Le lien reçu ouvre le front : renvoie l'appel que cette page fait à l'API.
     */
    private function verificationLink(): string
    {
        $email = self::getMailerMessage();
        self::assertInstanceOf(Email::class, $email);
        self::assertSame(1, preg_match('#^http://localhost/verify-email(\?\S+)$#m', (string) $email->getTextBody(), $match));

        // La page du front transmet la query string telle quelle.
        return '/api/verify-email'.$match[1];
    }

    /**
     * Relu en base : l'EntityManager du test ne voit pas les changements faits par les requêtes.
     */
    private function user(): User
    {
        $entityManager = self::getContainer()->get(EntityManagerInterface::class);
        $entityManager->clear();
        $user = $entityManager->getRepository(User::class)->findOneBy(['username' => 'guts']);
        self::assertInstanceOf(User::class, $user);

        return $user;
    }
}
