<?php

declare(strict_types=1);

namespace App\Tests\Api;

use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * GET /api/me : le compte connecté, pour le front.
 */
final class CurrentUserTest extends WebTestCase
{
    use ApiTestHelpers;

    public function testItReturnsTheAuthenticatedAccount(): void
    {
        $client = self::createClient();

        $data = $this->request($client, 'GET', '/api/me', as: 'moderator');

        self::assertResponseIsSuccessful();
        self::assertSame('moderator', $data['username']);
        self::assertSame(['ROLE_MODERATOR'], $data['roles']);
        self::assertResponseHeaderSame('Cache-Control', 'no-store, private');
    }

    public function testAnAnonymousRequestIsRejected(): void
    {
        $this->request(self::createClient(), 'GET', '/api/me');

        self::assertResponseStatusCodeSame(401);
    }
}
