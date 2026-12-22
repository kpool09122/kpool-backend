<?php

declare(strict_types=1);

namespace Source\Advertisement\Image\Infrastructure\Service;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use League\Flysystem\UnableToDeleteFile;
use League\Flysystem\UnableToReadFile;
use League\Flysystem\UnableToWriteFile;
use Psr\Log\LoggerInterface;
use RuntimeException;
use Source\Advertisement\Image\Application\Service\ImageStorageServiceInterface;
use Source\Shared\Application\Exception\InvalidBase64ImageException;
use Source\Shared\Domain\ValueObject\ImagePath;
use Throwable;

readonly class ImageStorageService implements ImageStorageServiceInterface
{
    public function __construct(
        private LoggerInterface $logger,
    ) {
    }

    /** @throws InvalidBase64ImageException
     * @throws RuntimeException */
    public function upload(string $base64EncodedImage): ImagePath
    {
        if (strlen($base64EncodedImage) > self::MAX_BASE64_LENGTH) {
            throw new InvalidBase64ImageException();
        }
        $bytes = base64_decode($base64EncodedImage, true);
        if ($bytes === false || strlen($bytes) > self::MAX_IMAGE_BYTES) {
            throw new InvalidBase64ImageException();
        }
        $size = @getimagesizefromstring($bytes);
        if ($size === false || ! in_array($size[2], [IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_WEBP], true)
            || $size[0] < 1 || $size[1] < 1 || $size[0] > 16383 || $size[1] > 16383 || $size[0] * $size[1] > 20000000) {
            throw new InvalidBase64ImageException();
        }
        $image = @imagecreatefromstring($bytes);
        if ($image === false) {
            throw new InvalidBase64ImageException();
        }
        imagepalettetotruecolor($image);
        imagesavealpha($image, true);
        ob_start();

        try {
            $encoded = imagewebp($image);
            $webp = ob_get_contents();
        } finally {
            ob_end_clean();
        }
        if (! $encoded || $webp === false || $webp === '') {
            throw UnableToWriteFile::atLocation('advertisement image');
        }
        $disk = Storage::disk('advertisement-images');
        $path = 'images/' . Str::uuid() . '.webp';
        if ($disk->exists($path)) {
            throw UnableToWriteFile::atLocation($path);
        }

        $imagePath = new ImagePath($path);

        try {
            if (! $disk->put($path, $webp, ['visibility' => 'private'])) {
                throw UnableToWriteFile::atLocation($path);
            }
            if (DB::transactionLevel() > 0) {
                DB::afterRollBack(fn () => $this->discardUpload($imagePath));
            }
        } catch (Throwable $exception) {
            $this->discardUpload($imagePath);

            throw $exception;
        }

        return $imagePath;
    }

    public function read(ImagePath $path): string
    {
        return Storage::disk('advertisement-images')->get((string) $path) ?? throw UnableToReadFile::fromLocation((string) $path);
    }

    public function delete(ImagePath $path): void
    {
        if (DB::transactionLevel() === 0) {
            $this->deleteFile($path);

            return;
        }

        DB::afterCommit(function () use ($path): void {
            try {
                $this->deleteFile($path);
            } catch (Throwable $exception) {
                report($exception);
            }
        });
    }

    private function deleteFile(ImagePath $path): void
    {
        if (! Storage::disk('advertisement-images')->delete((string) $path)) {
            throw UnableToDeleteFile::atLocation((string) $path);
        }
    }

    private function discardUpload(ImagePath $path): void
    {
        try {
            $this->deleteFile($path);
        } catch (Throwable $exception) {
            $this->logger->warning('Failed to delete advertisement image.', [
                'imagePath' => (string) $path,
                'exception' => $exception,
            ]);
        }
    }
}
