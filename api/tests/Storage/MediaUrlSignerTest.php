<?php

declare(strict_types=1);

namespace App\Tests\Storage;

use App\Entity\Chapter;
use App\Factory\ChapterFactory;
use App\Storage\MediaKey;
use App\Storage\MediaUrlSigner;
use League\Flysystem\FilesystemOperator;
use PHPUnit\Framework\Attributes\TestWith;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/**
 * Clés et URL signées du stockage objet (issue #46).
 */
final class MediaUrlSignerTest extends KernelTestCase
{
    use Factories;
    use ResetDatabase;

    public function testKeysAreGroupedBySeriesThenChapterThenPage(): void
    {
        $chapter = ChapterFactory::createOne();

        self::assertSame(
            \sprintf('series/%s/%s/abc/1600.webp', $chapter->getSeries()->getId(), $chapter->getId()),
            MediaKey::page($chapter, 'abc', '1600.webp'),
        );
    }

    public function testTheUrlTargetsThePublicEndpointAndExpires(): void
    {
        $chapter = ChapterFactory::createOne();
        $key = MediaKey::page($chapter, 'abc', '1600.webp');

        $url = (string) $this->sign($chapter, $key);

        // L'adresse vient de l'environnement (compose.yaml), mais ce n'est jamais celle du réseau interne.
        self::assertStringContainsString('/mangadex/'.$key.'?', $url);
        self::assertStringNotContainsString('//storage:', $url);
        parse_str((string) parse_url($url, \PHP_URL_QUERY), $query);
        self::assertArrayHasKey('X-Amz-Signature', $query);
        self::assertIsString($query['X-Amz-Expires']);
        self::assertEqualsWithDelta(3600, (int) $query['X-Amz-Expires'], 5);
    }

    #[TestWith(['uploads/secret.zip'])]
    #[TestWith(['{prefix}../autre/page.webp'])]
    #[TestWith(['{prefix}./page.webp'])]
    #[TestWith(['{prefix}'])]
    #[TestWith(['/{prefix}page.webp'])]
    public function testAKeyOutsideTheChapterIsNeverSigned(string $key): void
    {
        $chapter = ChapterFactory::createOne();

        self::assertNull($this->sign($chapter, str_replace('{prefix}', MediaKey::chapterPrefix($chapter), $key)));
    }

    public function testAnotherChapterIsNeverSigned(): void
    {
        [$chapter, $other] = ChapterFactory::createMany(2);

        self::assertNull($this->sign($chapter, MediaKey::page($other, 'abc', '1600.webp')));
    }

    public function testFilesAreWrittenAndReadBack(): void
    {
        $storage = self::getContainer()->get(FilesystemOperator::class.' $mediaStorage');
        self::assertInstanceOf(FilesystemOperator::class, $storage);

        $storage->write('series/a/b/page.webp', 'contenu');

        self::assertSame('contenu', $storage->read('series/a/b/page.webp'));
    }

    private function sign(Chapter $chapter, string $key): ?string
    {
        return self::getContainer()->get(MediaUrlSigner::class)->sign($chapter, $key);
    }
}
