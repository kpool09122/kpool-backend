<?php

declare(strict_types=1);

namespace Source\Advertisement\Image\Application\Service;

use RuntimeException;
use Source\Shared\Application\Exception\InvalidBase64ImageException;
use Source\Shared\Domain\ValueObject\ImagePath;

interface ImageStorageServiceInterface
{
    /**
     * トランザクション内で保存した画像は、ロールバック時に削除を試みる。
     *
     * @throws InvalidBase64ImageException
     * @throws RuntimeException
     */
    public function upload(string $base64EncodedImage): ImagePath;

    public function read(ImagePath $path): string;

    public function delete(ImagePath $path): void;
}
