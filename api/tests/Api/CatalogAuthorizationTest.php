<?php

declare(strict_types=1);

namespace App\Tests\Api;

use App\Entity\User;
use App\Factory\ChapterFactory;
use App\Factory\PageFactory;
use App\Factory\SeriesFactory;
use App\Factory\UserFactory;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\TestWith;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/**
 * Droits des uploaders et des modérateurs (issue #38), à travers l'API.
 * Anonymes et lecteurs : CatalogWriteTest. Matrice complète : CatalogVotersTest.
 */
final class CatalogAuthorizationTest extends WebTestCase
{
    use ApiTestHelpers;
    use Factories;
    use ResetDatabase;

    public function testUploaderOwnsTheSeriesAndChaptersTheyCreate(): void
    {
        $client = self::createClient();
        $alice = $this->createUploader('alice');
        $bob = $this->createUploader('bob');

        // `owner` est en lecture seule : impossible de créer au nom d'un autre.
        $series = $this->request($client, 'POST', '/api/series', ['title' => 'Berserk', 'owner' => '/api/users/'.$bob->getId()], as: 'alice');
        self::assertResponseStatusCodeSame(201);
        self::assertSame('alice', self::ownerOf($series));

        $this->request($client, 'POST', '/api/chapters', ['series' => $series['@id'], 'number' => '1', 'language' => 'fr'], as: 'alice');
        self::assertResponseStatusCodeSame(201);

        self::assertTrue(SeriesFactory::first()->isOwnedBy($alice));
        self::assertTrue(ChapterFactory::first()->isOwnedBy($alice));
    }

    public function testUploaderEditsTheirSeriesButCannotDeleteIt(): void
    {
        $client = self::createClient();
        $uri = '/api/series/'.SeriesFactory::createOne(['owner' => $this->createUploader('alice')])->getId();

        $this->request($client, 'PATCH', $uri, ['title' => 'Nouveau titre'], as: 'alice');
        self::assertResponseIsSuccessful();

        $this->request($client, 'DELETE', $uri, as: 'alice');
        self::assertResponseStatusCodeSame(403);
    }

    public function testUploaderEditsAndDeletesTheirChapter(): void
    {
        $client = self::createClient();
        $uri = '/api/chapters/'.ChapterFactory::new()->draft()->create(['owner' => $this->createUploader('alice')])->getId();

        $this->request($client, 'PATCH', $uri, ['title' => 'Nouveau titre'], as: 'alice');
        self::assertResponseIsSuccessful();

        $this->request($client, 'DELETE', $uri, as: 'alice');
        self::assertResponseStatusCodeSame(204);
    }

    public function testChapterCannotBeMovedToAnotherSeries(): void
    {
        $client = self::createClient();
        $chapter = ChapterFactory::createOne(['title' => 'Ancien titre', 'owner' => $this->createUploader('alice')]);
        $seriesId = $chapter->getSeries()->getId()?->toRfc4122();
        $otherSeries = SeriesFactory::createOne();

        // Toute la requête est refusée : le titre ne change pas non plus.
        $data = $this->request($client, 'PATCH', '/api/chapters/'.$chapter->getId(), [
            'title' => 'Nouveau titre',
            'series' => '/api/series/'.$otherSeries->getId(),
        ], as: 'alice');
        self::assertResponseStatusCodeSame(400);
        self::assertIsString($data['detail']);
        self::assertStringContainsString('series', $data['detail']);

        self::assertSame(
            ['title' => 'Ancien titre', 'series_id' => $seriesId],
            self::getContainer()->get(EntityManagerInterface::class)->getConnection()->fetchAssociative(
                'SELECT title, series_id FROM chapter WHERE id = ?',
                [$chapter->getId()?->toRfc4122()],
            ),
        );
    }

    public function testUploaderCanRevertTheirPublishedChapterToDraft(): void
    {
        $client = self::createClient();
        $uri = '/api/chapters/'.ChapterFactory::createOne(['owner' => $this->createUploader('alice')])->getId();

        $this->request($client, 'GET', $uri);
        self::assertResponseIsSuccessful();

        $this->request($client, 'PATCH', $uri, ['status' => 'draft'], as: 'alice');
        self::assertResponseIsSuccessful();

        $data = $this->request($client, 'GET', $uri, as: 'alice');
        self::assertResponseIsSuccessful();
        self::assertSame('draft', $data['status']);

        $this->request($client, 'GET', $uri);
        self::assertResponseStatusCodeSame(404);
    }

    public function testUploaderCannotTouchTheContentOfAnother(): void
    {
        $client = self::createClient();
        $this->createUploader('alice');
        $chapter = ChapterFactory::createOne(['owner' => $this->createUploader('bob')]);
        $page = PageFactory::createOne(['chapter' => $chapter]);

        $this->request($client, 'PATCH', '/api/series/'.$chapter->getSeries()->getId(), ['title' => 'X'], as: 'alice');
        self::assertResponseStatusCodeSame(403);

        foreach (['/api/chapters/'.$chapter->getId(), '/api/pages/'.$page->getId()] as $uri) {
            $this->request($client, 'PATCH', $uri, [], as: 'alice');
            self::assertResponseStatusCodeSame(403);
            $this->request($client, 'DELETE', $uri, as: 'alice');
            self::assertResponseStatusCodeSame(403);
        }
    }

    public function testUploaderAddsPagesOnlyToTheirChapters(): void
    {
        $client = self::createClient();
        $own = ChapterFactory::createOne(['owner' => $this->createUploader('alice')]);
        $other = ChapterFactory::createOne(['owner' => $this->createUploader('bob')]);
        $payload = ['position' => 1, 'image' => 'pages/x.webp', 'width' => 800, 'height' => 1200, 'hash' => str_repeat('f', 64)];

        $this->request($client, 'POST', '/api/pages', ['chapter' => '/api/chapters/'.$own->getId()] + $payload, as: 'alice');
        self::assertResponseStatusCodeSame(201);

        $this->request($client, 'POST', '/api/pages', ['chapter' => '/api/chapters/'.$other->getId()] + $payload, as: 'alice');
        self::assertResponseStatusCodeSame(403);
    }

    public function testModeratorEditsAndDeletesAnyContent(): void
    {
        $client = self::createClient();
        $chapter = ChapterFactory::new()->draft()->create(['owner' => $this->createUploader('alice')]);

        foreach (['/api/chapters/'.$chapter->getId(), '/api/series/'.$chapter->getSeries()->getId()] as $uri) {
            $this->request($client, 'PATCH', $uri, ['title' => 'Modéré'], as: 'moderator');
            self::assertResponseIsSuccessful();
            $this->request($client, 'DELETE', $uri, as: 'moderator');
            self::assertResponseStatusCodeSame(204);
        }
    }

    #[TestWith(['/api/authors'])]
    #[TestWith(['/api/genres'])]
    #[TestWith(['/api/tags'])]
    public function testModeratorManagesCatalogTermsButUploaderCannot(string $collection): void
    {
        $client = self::createClient();
        $this->createUploader('alice');

        $term = $this->request($client, 'POST', $collection, ['name' => 'Nouveau'], as: 'moderator');
        self::assertResponseStatusCodeSame(201);
        self::assertIsString($term['@id']);

        $this->request($client, 'POST', $collection, ['name' => 'Autre'], as: 'alice');
        self::assertResponseStatusCodeSame(403);
        $this->request($client, 'PATCH', $term['@id'], ['name' => 'Autre'], as: 'alice');
        self::assertResponseStatusCodeSame(403);
        $this->request($client, 'DELETE', $term['@id'], as: 'alice');
        self::assertResponseStatusCodeSame(403);

        $this->request($client, 'PATCH', $term['@id'], ['name' => 'Renommé'], as: 'moderator');
        self::assertResponseIsSuccessful();
        $this->request($client, 'DELETE', $term['@id'], as: 'moderator');
        self::assertResponseStatusCodeSame(204);
    }

    public function testDraftsAreVisibleToTheirOwnerAndModeratorsOnly(): void
    {
        $client = self::createClient();
        $alice = $this->createUploader('alice');
        $this->createUploader('bob');
        // Propriétaire d'un brouillon, mais sans ROLE_UPLOADER.
        $carol = UserFactory::new()->verified()->create(['username' => 'carol', 'plainPassword' => 'carol']);

        ChapterFactory::createOne(['title' => 'Publié']);
        $draft = ChapterFactory::new()->draft()->create(['title' => 'Brouillon', 'owner' => $alice]);
        $page = PageFactory::createOne(['chapter' => $draft]);
        ChapterFactory::new()->draft()->create(['title' => 'Ancien brouillon', 'owner' => $carol]);

        foreach (['alice' => 2, 'bob' => 1, 'carol' => 1, 'reader' => 1, 'moderator' => 3] as $username => $visible) {
            $data = $this->request($client, 'GET', '/api/chapters', as: $username);
            self::assertCount($visible, self::column($data, 'id'), $username);
            self::assertSame($visible, $data['totalItems'], $username);

            foreach (['/api/chapters/'.$draft->getId(), '/api/pages/'.$page->getId()] as $uri) {
                $this->request($client, 'GET', $uri, as: $username);
                self::assertResponseStatusCodeSame(\in_array($username, ['alice', 'moderator'], true) ? 200 : 404);
            }
        }
    }

    public function testOwnerIsVisibleToThemselvesAndModeratorsOnly(): void
    {
        $client = self::createClient();
        $alice = $this->createUploader('alice');
        $this->createUploader('bob');
        $series = SeriesFactory::createOne(['owner' => $alice]);
        $chapter = ChapterFactory::createOne(['series' => $series, 'owner' => $alice]);

        foreach (['/api/series' => $series, '/api/chapters' => $chapter] as $collection => $content) {
            foreach (['alice' => true, 'moderator' => true, 'bob' => false, 'reader' => false, '' => false] as $username => $visible) {
                $as = '' === $username ? null : $username;
                $item = $this->request($client, 'GET', $collection.'/'.$content->getId(), as: $as);
                $list = $this->request($client, 'GET', $collection, as: $as);

                foreach ([$item, self::firstOf($list, 'member')] as $data) {
                    self::assertResponseIsSuccessful();
                    if (!$visible) {
                        self::assertArrayNotHasKey('owner', $data, $collection.' '.$username);
                        continue;
                    }
                    self::assertSame('alice', self::ownerOf($data));
                    self::assertStringNotContainsString((string) $alice->getEmail(), json_encode($data, \JSON_THROW_ON_ERROR));
                }
            }
        }
    }

    public function testOwnerVisibilityIsDecidedForEachItemOfAList(): void
    {
        $client = self::createClient();
        ChapterFactory::createOne(['title' => 'Alice', 'owner' => $this->createUploader('alice')]);
        ChapterFactory::createOne(['title' => 'Bob', 'owner' => $this->createUploader('bob')]);
        ChapterFactory::createOne(['title' => 'Personne']);

        $data = $this->request($client, 'GET', '/api/chapters', as: 'alice');

        self::assertCount(3, self::column($data, 'title'));
        self::assertCount(1, self::column($data, 'owner'));
    }

    public function testOwnDraftsStillRespectTheOtherFilters(): void
    {
        $client = self::createClient();
        $alice = $this->createUploader('alice');
        ChapterFactory::new()->draft()->create(['language' => 'fr', 'owner' => $alice]);
        ChapterFactory::new()->draft()->create(['language' => 'en', 'owner' => $alice]);

        $data = $this->request($client, 'GET', '/api/chapters?language=fr', as: 'alice');

        self::assertSame(['fr'], self::column($data, 'language'));
    }

    public function testDeletingAnAccountKeepsItsContentWithoutOwner(): void
    {
        $alice = $this->createUploader('alice');
        $chapter = ChapterFactory::createOne(['owner' => $alice]);

        $connection = self::getContainer()->get(EntityManagerInterface::class)->getConnection();
        $connection->executeStatement('DELETE FROM "user" WHERE id = ?', [$alice->getId()?->toRfc4122()]);

        self::assertSame(
            ['owner_id' => null],
            $connection->fetchAssociative('SELECT owner_id FROM chapter WHERE id = ?', [$chapter->getId()?->toRfc4122()]),
        );
    }

    /**
     * @param array<mixed> $data
     */
    private static function ownerOf(array $data): mixed
    {
        self::assertIsArray($data['owner'] ?? null);

        return $data['owner']['username'] ?? null;
    }

    /**
     * Compte en base, et non en mémoire : lui seul peut être propriétaire d'un contenu.
     */
    private function createUploader(string $username): User
    {
        return UserFactory::new()->verified()->uploader()->create(['username' => $username, 'plainPassword' => $username]);
    }
}
