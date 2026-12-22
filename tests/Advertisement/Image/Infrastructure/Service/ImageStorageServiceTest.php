<?php

declare(strict_types=1);

namespace Tests\Advertisement\Image\Infrastructure\Service;

use Illuminate\Contracts\Debug\ExceptionHandler;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use League\Flysystem\UnableToWriteFile;
use Mockery;
use PDOException;
use PHPUnit\Framework\Attributes\Group;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;
use Ramsey\Uuid\Uuid;
use Ramsey\Uuid\UuidInterface;
use RuntimeException;
use Source\Advertisement\Image\Infrastructure\Service\ImageStorageService;
use Source\Shared\Application\Exception\InvalidBase64ImageException;
use Source\Shared\Domain\ValueObject\ImagePath;
use Tests\Helper\AdvertisementImageTestData;
use Tests\TestCase;

class ImageStorageServiceTest extends TestCase
{
    #[Group('useDb')]
    public function testFileDeletionWaitsForOutermostCommitAndSkipsRolledBackWork(): void
    {
        $disk = Storage::fake('advertisement-images');
        $imageStorageService = new ImageStorageService(new NullLogger());
        $committed = new ImagePath('images/committed.webp');
        $rolledBack = new ImagePath('images/rolled-back.webp');
        $disk->put((string) $committed, 'webp');
        $disk->put((string) $rolledBack, 'webp');

        DB::transaction(fn () => $imageStorageService->delete($committed));
        $disk->assertExists((string) $committed);

        DB::beginTransaction();
        $imageStorageService->delete($rolledBack);
        DB::rollBack();

        DB::commit();
        DB::beginTransaction();
        $disk->assertMissing((string) $committed);
        $disk->assertExists((string) $rolledBack);
    }

    #[Group('useDb')]
    public function testFileDeletionFailureIsReportedAfterCommit(): void
    {
        $path = new ImagePath('images/failed.webp');
        $failure = new RuntimeException('Storage unavailable');
        $disk = Mockery::mock(Filesystem::class);
        $disk->shouldReceive('delete')->once()->with((string) $path)->andThrow($failure);
        Storage::shouldReceive('disk')->once()->with('advertisement-images')->andReturn($disk);
        $handler = $this->createMock(ExceptionHandler::class);
        $handler->expects(self::once())->method('report')->with($failure);
        $this->app()->instance(ExceptionHandler::class, $handler);

        (new ImageStorageService(new NullLogger()))->delete($path);
        DB::commit();
        DB::beginTransaction();
    }

    #[Group('useDb')]
    public function testOuterRollbackRemovesNestedUploadAndKeepsPreviouslyCommittedImage(): void
    {
        $disk = Storage::fake('advertisement-images');
        $imageStorageService = new ImageStorageService(new NullLogger());
        $encodedImage = AdvertisementImageTestData::encodedImage();
        $committed = $imageStorageService->upload($encodedImage);
        DB::commit();

        DB::beginTransaction();
        $pending = DB::transaction(fn () => $imageStorageService->upload($encodedImage));
        $disk->assertExists((string) $pending);
        DB::rollBack();
        DB::beginTransaction();

        $disk->assertExists((string) $committed);
        $disk->assertMissing((string) $pending);
    }

    #[Group('useDb')]
    public function testCommitFailureRemovesUploadedImage(): void
    {
        $disk = Storage::fake('advertisement-images');
        DB::rollBack();

        try {
            DB::transaction(function () use ($disk): void {
                DB::statement('CREATE TEMP TABLE upload_commit_test (id int UNIQUE DEFERRABLE INITIALLY DEFERRED) ON COMMIT DROP');
                DB::insert('INSERT INTO upload_commit_test VALUES (1), (1)');
                $path = (new ImageStorageService(new NullLogger()))->upload(AdvertisementImageTestData::encodedImage());
                $disk->assertExists((string) $path);
            });
            self::fail('The deferred constraint must fail at commit.');
        } catch (PDOException $exception) {
            self::assertNotInstanceOf(QueryException::class, $exception);
            self::assertSame('23505', $exception->getCode());
            self::assertSame([], $disk->allFiles());
        } finally {
            DB::beginTransaction();
        }
    }

    #[Group('useDb')]
    public function testCleanupFailureIsLoggedAndPreservesOriginalException(): void
    {
        $disk = Mockery::mock(Filesystem::class);
        $disk->shouldReceive('exists')->once()->andReturnFalse();
        $disk->shouldReceive('put')->once()->andReturnTrue();
        $disk->shouldReceive('delete')->once()->andThrow(new RuntimeException('Storage unavailable'));
        Storage::shouldReceive('disk')->with('advertisement-images')->andReturn($disk);
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects($this->once())->method('warning');
        $imageStorageService = new ImageStorageService($logger);
        $failure = new RuntimeException('Persistence failed');

        try {
            DB::transaction(function () use ($imageStorageService, $failure): void {
                $imageStorageService->upload(AdvertisementImageTestData::encodedImage());

                throw $failure;
            });
        } catch (RuntimeException $exception) {
            self::assertSame($failure, $exception);
        }
    }

    public function testPreservesDimensionsAndStoresPrivateWebpWithDistinctPaths(): void
    {
        Storage::fake('advertisement-images');
        $image = imagecreatetruecolor(1600, 800);
        ob_start();
        imagepng($image);
        $bytes = ob_get_clean();
        self::assertIsString($bytes);
        $imageStorageService = new ImageStorageService(new NullLogger());
        $path = $imageStorageService->upload(base64_encode($bytes));
        $second = $imageStorageService->upload(base64_encode($bytes));
        self::assertNotSame((string) $path, (string) $second);
        $stored = $imageStorageService->read($path);
        $size = getimagesizefromstring($stored);
        self::assertNotFalse($size);
        self::assertSame([1600, 800, IMAGETYPE_WEBP], array_slice($size, 0, 3));
        self::assertSame('private', Storage::disk('advertisement-images')->getVisibility((string) $path));
        $imageStorageService->delete($path);
        Storage::disk('advertisement-images')->assertMissing((string) $path);
        Storage::disk('advertisement-images')->assertExists((string) $second);
    }

    public function testSupportedJpegPngWebpAndPalettePngPreserveOriginalDimensions(): void
    {
        Storage::fake('advertisement-images');
        $imageStorageService = new ImageStorageService(new NullLogger());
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
            $path = $imageStorageService->upload(base64_encode($bytes));
            $size = getimagesizefromstring($imageStorageService->read($path));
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
            (new ImageStorageService(new NullLogger()))->upload(AdvertisementImageTestData::encodedImage());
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
                (new ImageStorageService(new NullLogger()))->upload(AdvertisementImageTestData::encodedImage());
                self::fail('Partial write must fail.');
            } catch (UnableToWriteFile) {
                self::assertSame([], $real->allFiles());
            }
            Storage::swap($manager);
        }
    }

    public function testAcceptsFiveMiBAndRejectsOneMoreByteWithTheSameBase64Length(): void
    {
        $disk = Storage::fake('advertisement-images');
        $imageStorageService = new ImageStorageService(new NullLogger());
        $png = base64_decode(AdvertisementImageTestData::encodedImage(), true);
        self::assertIsString($png);
        $bytes = str_pad($png, 5 * 1024 * 1024, "\0");
        $encoded = base64_encode($bytes);
        $oversized = base64_encode($bytes . "\0");
        self::assertSame(strlen($encoded), strlen($oversized));

        $path = $imageStorageService->upload($encoded);
        $disk->assertExists((string) $path);

        $this->expectException(InvalidBase64ImageException::class);
        $imageStorageService->upload($oversized);
    }

    public function testRejectsInvalidUnsupportedAndOversizedInputWithoutWriting(): void
    {
        Storage::fake('advertisement-images');
        $imageStorageService = new ImageStorageService(new NullLogger());
        foreach (['!', base64_encode('not an image'), base64_encode('<svg xmlns="http://www.w3.org/2000/svg"/>'), str_repeat('A', 6_990_509)] as $input) {
            try {
                $imageStorageService->upload($input);
                self::fail('Invalid input must fail.');
            } catch (InvalidBase64ImageException) {
                self::assertSame([], Storage::disk('advertisement-images')->allFiles());
            }
        }
    }
}
