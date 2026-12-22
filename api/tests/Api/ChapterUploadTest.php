<?php

declare(strict_types=1);

namespace App\Tests\Api;

use App\Entity\Chapter;
use App\Entity\ChapterUpload;
use App\Entity\User;
use App\Enum\ChapterStatus;
use App\Factory\ChapterFactory;
use App\Factory\ChapterUploadFactory;
use App\Factory\UserFactory;
use App\Tests\Upload\TestFiles;
use App\Upload\UploadLimits;
use League\Flysystem\FilesystemOperator;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/**
 * Envoi des pages d'un chapitre (issue #44) : fichiers acceptés, ordre, droits.
 */
final class ChapterUploadTest extends WebTestCase
{
    use ApiTestHelpers;
    use Factories;
    use ResetDatabase;
    use TestFiles;

    public function testImagesAreStoredInTheOrderSent(): void
    {
        $client = self::createClient();
        $chapter = $this->draftOf('alice');

        $data = $this->upload($client, $chapter, [
            $this->uploaded($this->testFile(self::png(seed: 1)), 'z.png'),
            $this->uploaded($this->testFile(self::png(seed: 2)), 'a.png'),
        ]);

        self::assertResponseStatusCodeSame(202);
        self::assertSame('pending', $data['status']);
        self::assertSame('/api/chapters/'.$chapter->getId(), $data['chapter']);

        $upload = $this->lastUpload();
        self::assertSame([$upload->getDirectory().'/0001.png', $upload->getDirectory().'/0002.png'], $upload->getFiles());
        self::assertSame(self::png(seed: 1), $this->storage()->read($upload->getFiles()[0]));
    }

    public function testAnArchiveIsRecognizedByItsContent(): void
    {
        $client = self::createClient();

        // `.cbz` : ni l'extension ni le type annoncé ne comptent.
        $this->upload($client, $this->draftOf('alice'), [$this->uploaded($this->zip(['1.png' => self::png()]), 'chapitre.cbz')]);

        self::assertResponseStatusCodeSame(202);
        $upload = $this->lastUpload();
        self::assertSame([$upload->getDirectory().'/archive.zip'], $upload->getFiles());
    }

    public function testInvalidFilesAreRejectedOneByOne(): void
    {
        $client = self::createClient();

        $data = $this->upload($client, $this->draftOf('alice'), [
            $this->uploaded($this->testFile(self::png()), '1.png'),
            $this->uploaded($this->testFile('<?php echo 1;'), '2.png'),
            $this->uploaded($this->zip(['1.png' => self::png()]), '3.zip'),
            $this->uploaded($this->testFile(self::png().str_repeat("\0", UploadLimits::MAX_IMAGE_BYTES)), '4.png'),
        ]);

        self::assertResponseStatusCodeSame(422);
        self::assertIsArray($data['violations']);
        self::assertSame(['files[1]', 'files[2]', 'files[3]'], array_column($data['violations'], 'propertyPath'));
        ChapterUploadFactory::assert()->empty();
    }

    public function testAtLeastOneFileIsRequired(): void
    {
        $client = self::createClient();

        $data = $this->upload($client, $this->draftOf('alice'), []);

        self::assertResponseStatusCodeSame(422);
        self::assertSame('Envoie une archive ZIP/CBZ ou au moins une image.', self::firstOf($data, 'violations')['message']);
    }

    public function testARequestEmptiedByPhpGets413(): void
    {
        $client = self::createClient();

        $this->upload($client, $this->draftOf('alice'), [], ['CONTENT_LENGTH' => (string) \PHP_INT_MAX]);

        self::assertResponseStatusCodeSame(413);
    }

    public function testASecondUploadWaitsForTheFirst(): void
    {
        $client = self::createClient();
        $chapter = $this->draftOf('alice');
        ChapterUploadFactory::createOne(['chapter' => $chapter]);

        $this->upload($client, $chapter, [$this->uploaded($this->testFile(self::png()), '1.png')]);

        self::assertResponseStatusCodeSame(409);
    }

    public function testOnlyTheOwnerAndModeratorsUpload(): void
    {
        $client = self::createClient();
        $draft = $this->draftOf('alice');
        $this->createUploader('bob');
        $published = ChapterFactory::createOne(['status' => ChapterStatus::Published]);

        foreach ([[$draft, 'bob', 404], [$published, 'bob', 403], [$draft, 'reader', 403], [$draft, null, 401], [$draft, 'moderator', 202]] as [$chapter, $as, $status]) {
            $this->upload($client, $chapter, [$this->uploaded($this->testFile(self::png()), '1.png')], as: $as);
            self::assertResponseStatusCodeSame($status, (string) $as);
        }
    }

    public function testOnlyTheOwnerAndModeratorsSeeAnUpload(): void
    {
        $client = self::createClient();
        $upload = ChapterUploadFactory::createOne(['chapter' => $this->draftOf('alice')]);
        $this->createUploader('bob');

        foreach (['alice' => 200, 'moderator' => 200, 'bob' => 403, 'reader' => 403] as $username => $status) {
            $data = $this->request($client, 'GET', '/api/chapter_uploads/'.$upload->getId(), as: $username);
            self::assertResponseStatusCodeSame($status, $username);
        }
        self::assertArrayNotHasKey('files', $data);
    }

    /**
     * @param list<UploadedFile>    $files
     * @param array<string, string> $server
     *
     * @return array<mixed>
     */
    private function upload(KernelBrowser $client, Chapter $chapter, array $files, array $server = [], ?string $as = 'alice'): array
    {
        $client->request('POST', '/api/chapters/'.$chapter->getId().'/uploads', files: ['files' => $files], server: $server + [
            'CONTENT_TYPE' => 'multipart/form-data; boundary=x',
            'HTTP_ACCEPT' => 'application/ld+json',
            'HTTP_ACCEPT_LANGUAGE' => 'fr',
        ] + (null === $as ? [] : ['PHP_AUTH_USER' => $as, 'PHP_AUTH_PW' => $as]));

        $data = json_decode((string) $client->getResponse()->getContent(), true, flags: \JSON_THROW_ON_ERROR);
        self::assertIsArray($data);

        return $data;
    }

    private function draftOf(string $username): Chapter
    {
        return ChapterFactory::new()->draft()->create(['owner' => $this->createUploader($username)]);
    }

    private function createUploader(string $username): User
    {
        return UserFactory::new()->verified()->uploader()->create(['username' => $username, 'plainPassword' => $username]);
    }

    private function lastUpload(): ChapterUpload
    {
        return ChapterUploadFactory::last();
    }

    private function storage(): FilesystemOperator
    {
        $storage = self::getContainer()->get(FilesystemOperator::class.' $mediaStorage');
        self::assertInstanceOf(FilesystemOperator::class, $storage);

        return $storage;
    }
}
