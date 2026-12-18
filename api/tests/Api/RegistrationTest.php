<?php

declare(strict_types=1);

namespace App\Tests\Api;

use App\Entity\User;
use App\Factory\UserFactory;
use App\Repository\UserRepository;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/**
 * Inscription et connexion des comptes en base (issue #36).
 */
final class RegistrationTest extends WebTestCase
{
    use ApiTestHelpers;
    use Factories;
    use ResetDatabase;

    public function testRegistrationCreatesAnUnverifiedAccountWithAHashedPassword(): void
    {
        $client = self::createClient();

        $data = $this->request($client, 'POST', '/api/register', [
            'username' => 'guts_1989',
            'email' => 'Guts@Example.com',
            'plainPassword' => 'dragonslayer',
        ]);

        self::assertResponseStatusCodeSame(201);
        self::assertSame('guts_1989', $data['username']);
        self::assertArrayNotHasKey('email', $data);
        self::assertArrayNotHasKey('password', $data);
        self::assertArrayNotHasKey('plainPassword', $data);

        $user = self::getContainer()->get(UserRepository::class)->findOneBy(['username' => 'guts_1989']);
        self::assertInstanceOf(User::class, $user);
        self::assertSame('guts@example.com', $user->getEmail());
        self::assertFalse($user->isVerified());
        self::assertNotSame('dragonslayer', $user->getPassword());
        self::assertTrue(self::getContainer()->get(UserPasswordHasherInterface::class)->isPasswordValid($user, 'dragonslayer'));
    }

    public function testRolesAndVerificationCannotBeSetByTheClient(): void
    {
        $client = self::createClient();

        $this->request($client, 'POST', '/api/register', [
            'username' => 'griffith',
            'email' => 'griffith@example.com',
            'plainPassword' => 'falcon-of-light',
            'roles' => ['ROLE_ADMIN'],
            'verified' => true,
        ]);

        self::assertResponseStatusCodeSame(201);
        $user = self::getContainer()->get(UserRepository::class)->findOneBy(['username' => 'griffith']);
        self::assertInstanceOf(User::class, $user);
        self::assertSame(['ROLE_USER'], $user->getRoles());
        self::assertFalse($user->isVerified());
    }

    public function testATakenUsernameIsRejectedWith422(): void
    {
        $client = self::createClient();
        UserFactory::createOne(['username' => 'guts']);

        $data = $this->request($client, 'POST', '/api/register', [
            'username' => 'guts',
            'email' => 'other@example.com',
            'plainPassword' => 'dragonslayer',
        ]);

        self::assertResponseStatusCodeSame(422);
        self::assertSame('username', self::firstOf($data, 'violations')['propertyPath']);
        self::assertSame("Ce nom d'utilisateur est déjà pris.", self::firstOf($data, 'violations')['message']);
    }

    public function testATakenEmailIsRejectedWith422WhateverItsCase(): void
    {
        $client = self::createClient();
        UserFactory::createOne(['email' => 'guts@example.com']);

        $data = $this->request($client, 'POST', '/api/register', [
            'username' => 'other',
            'email' => 'GUTS@example.com',
            'plainPassword' => 'dragonslayer',
        ]);

        self::assertResponseStatusCodeSame(422);
        self::assertSame('email', self::firstOf($data, 'violations')['propertyPath']);
    }

    public function testAMissingPasswordIsRejectedWith422(): void
    {
        $client = self::createClient();

        $data = $this->request($client, 'POST', '/api/register', [
            'username' => 'guts',
            'email' => 'guts@example.com',
        ]);

        self::assertResponseStatusCodeSame(422);
        self::assertSame('plainPassword', self::firstOf($data, 'violations')['propertyPath']);
    }

    public function testAnUnverifiedUserCannotLogIn(): void
    {
        $client = self::createClient();
        UserFactory::createOne(['username' => 'guts']);

        $this->requestAs($client, 'guts', UserFactory::DEFAULT_PASSWORD);

        self::assertResponseStatusCodeSame(401);
    }

    public function testAVerifiedUserLogsInWithTheirUsername(): void
    {
        $client = self::createClient();
        UserFactory::new()->verified()->create(['username' => 'guts']);

        $this->requestAs($client, 'guts', UserFactory::DEFAULT_PASSWORD);

        // Authentifié (pas 401) mais pas administrateur : l'écriture du catalogue reste interdite.
        self::assertResponseStatusCodeSame(403);
    }

    public function testAWrongPasswordIsRejected(): void
    {
        $client = self::createClient();
        UserFactory::new()->verified()->create(['username' => 'guts']);

        $this->requestAs($client, 'guts', 'wrong-password');

        self::assertResponseStatusCodeSame(401);
    }

    /**
     * Opération réservée aux administrateurs : 401 si l'authentification échoue, 403 sinon.
     */
    private function requestAs(KernelBrowser $client, string $username, string $password): void
    {
        $client->request('POST', '/api/genres', server: [
            'HTTP_ACCEPT' => 'application/ld+json',
            'CONTENT_TYPE' => 'application/ld+json',
            'PHP_AUTH_USER' => $username,
            'PHP_AUTH_PW' => $password,
        ], content: '{"name":"Dark fantasy"}');
    }
}
