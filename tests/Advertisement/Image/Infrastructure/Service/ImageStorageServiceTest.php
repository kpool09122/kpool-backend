<?php

declare(strict_types=1);

namespace Tests\Advertisement\Image\Infrastructure\Service;

use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use League\Flysystem\UnableToWriteFile;
use Mockery;
use Ramsey\Uuid\Uuid;
use Ramsey\Uuid\UuidInterface;
use Source\Advertisement\Image\Infrastructure\Service\ImageStorageService;
use Source\Shared\Application\Exception\InvalidBase64ImageException;
use Tests\Helper\AdvertisementImageTestData;
use Tests\TestCase;

class ImageStorageServiceTest extends TestCase
{
    public function testPreservesDimensionsAndStoresPrivateWebpWithDistinctPaths(): void
    {
        Storage::fake('advertisement-images');
        $image = imagecreatetruecolor(1600, 800);
        ob_start();
        imagepng($image);
        $bytes = ob_get_clean();
        self::assertIsString($bytes);
        $service = new ImageStorageService();
        $path = $service->upload(base64_encode($bytes));
        $second = $service->upload(base64_encode($bytes));
        self::assertNotSame((string) $path, (string) $second);
        $stored = $service->read($path);
        $size = getimagesizefromstring($stored);
        self::assertNotFalse($size);
        self::assertSame([1600, 800, IMAGETYPE_WEBP], array_slice($size, 0, 3));
        self::assertSame('private', Storage::disk('advertisement-images')->getVisibility((string) $path));
        $service->delete($path);
        Storage::disk('advertisement-images')->assertMissing((string) $path);
        Storage::disk('advertisement-images')->assertExists((string) $second);
    }

    public function testSupportedJpegPngWebpAndPalettePngPreserveOriginalDimensions(): void
    {
        Storage::fake('advertisement-images');
        $service = new ImageStorageService();
        foreach (['jpeg', 'png', 'webp', 'palettePng'] as $format) {
            $image = $format === 'palettePng' ? imagecreate(123, 47) : imagecreatetruecolor(123, 47);
            imagecolorallocate($image, 25, 50, 100);
            ob_start();
            match ($format) {
                'jpeg' => imagejpeg($image),
                'webp' => imagewebp($image),
                default => imagepng($image),
            };
            $bytes = ob_get_clean();
            self::assertIsString($bytes);
            $path = $service->upload(base64_encode($bytes));
            $size = getimagesizefromstring($service->read($path));
            self::assertNotFalse($size);
            self::assertSame([123, 47, IMAGETYPE_WEBP], array_slice($size, 0, 3));
        }
    }

    public function testExistingPathIsNeverOverwritten(): void
    {
        Storage::fake('advertisement-images');
        Str::createUuidsUsing(static fn (): UuidInterface => Uuid::fromString('00000000-0000-7000-8000-000000000001'));
        $disk = Storage::disk('advertisement-images');
        $path = 'images/00000000-0000-7000-8000-000000000001.webp';
        $disk->put($path, 'original');

        try {
            (new ImageStorageService())->upload(AdvertisementImageTestData::encodedImage());
            self::fail('Existing paths must not be overwritten.');
        } catch (UnableToWriteFile) {
            self::assertSame('original', $disk->get($path));
        } finally {
            Str::createUuidsNormally();
        }
    }

    public function testPartialWriteIsCleanedForFalseAndThrownFailures(): void
    {
        $manager = Storage::getFacadeRoot();
        foreach ([false, true] as $throw) {
            $real = Storage::fake('advertisement-images');
            $disk = Mockery::mock(Filesystem::class);
            $disk->shouldReceive('exists')->once()->andReturn(false);
            $disk->shouldReceive('put')->once()->andReturnUsing(static function (string $path, string $bytes, array $options) use ($real, $throw): bool {
                $real->put($path, $bytes, $options);
                if ($throw) {
                    throw UnableToWriteFile::atLocation($path);
                }

                return false;
            });
            $disk->shouldReceive('delete')->once()->andReturnUsing(static fn (string $path): bool => $real->delete($path));
            Storage::shouldReceive('disk')->with('advertisement-images')->andReturn($disk);

            try {
                (new ImageStorageService())->upload(AdvertisementImageTestData::encodedImage());
                self::fail('Partial write must fail.');
            } catch (UnableToWriteFile) {
                self::assertSame([], $real->allFiles());
            }
            Storage::swap($manager);
        }
    }

    public function testRejectsInvalidUnsupportedAndOversizedInputWithoutWriting(): void
    {
        Storage::fake('advertisement-images');
        $service = new ImageStorageService();
        foreach (['!', base64_encode('not an image'), base64_encode('<svg xmlns="http://www.w3.org/2000/svg"/>'), str_repeat('A', 13981017)] as $input) {
            try {
                $service->upload($input);
                self::fail('Invalid input must fail.');
            } catch (InvalidBase64ImageException) {
                self::assertSame([], Storage::disk('advertisement-images')->allFiles());
            }
        }
    }
}
