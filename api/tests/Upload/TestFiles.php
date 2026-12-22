<?php

declare(strict_types=1);

namespace App\Tests\Upload;

use PHPUnit\Framework\Attributes\After;
use Symfony\Component\HttpFoundation\File\UploadedFile;

/**
 * Fichiers de test fabriqués à la volée, sans extension PHP d'image : un vrai PNG, un vrai ZIP.
 */
trait TestFiles
{
    /** @var list<string> */
    private array $testFiles = [];

    #[After]
    protected function removeTestFiles(): void
    {
        array_map(static fn (string $path): bool => !is_file($path) || unlink($path), $this->testFiles);
        $this->testFiles = [];
    }

    /**
     * Dégradé vertical. Un autre `$seed` donne une autre image.
     *
     * @param int<0, 255> $seed
     */
    private static function png(int $width = 8, int $height = 12, int $seed = 0): string
    {
        $rows = '';
        for ($y = 0; $y < $height; ++$y) {
            $rows .= "\0".str_repeat(\chr(($y + $seed) % 256).\chr($seed % 256).\chr(128), $width);
        }
        $chunk = static fn (string $type, string $data): string => pack('N', mb_strlen($data, '8bit')).$type.$data.pack('N', crc32($type.$data));

        return "\x89PNG\r\n\x1a\n"
            .$chunk('IHDR', pack('NNC5', $width, $height, 8, 2, 0, 0, 0))
            .$chunk('IDAT', (string) gzcompress($rows))
            .$chunk('IEND', '');
    }

    /**
     * @param array<string, string> $entries nom → contenu
     */
    private function zip(array $entries): string
    {
        $path = $this->testFile('');
        $zip = new \ZipArchive();
        self::assertTrue($zip->open($path, \ZipArchive::OVERWRITE));
        foreach ($entries as $name => $content) {
            $zip->addFromString($name, $content);
        }
        $zip->close();

        return $path;
    }

    private function testFile(string $content): string
    {
        $path = tempnam(sys_get_temp_dir(), 'mangadex-test-');
        self::assertIsString($path);
        file_put_contents($path, $content);
        $this->testFiles[] = $path;

        return $path;
    }

    private function uploaded(string $path, string $name): UploadedFile
    {
        return new UploadedFile($path, $name, test: true);
    }
}
