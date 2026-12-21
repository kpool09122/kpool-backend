<?php

declare(strict_types=1);

namespace Source\Advertisement\Image\Application\Service;

use RuntimeException;
use Source\Shared\Application\Exception\InvalidBase64ImageException;
use Source\Shared\Domain\ValueObject\ImagePath;

interface ImageStorageServiceInterface
{
    public const int MAX_IMAGE_BYTES = 5 * 1024 * 1024;
    public const int MAX_BASE64_LENGTH = 6_990_508;

    /**
     * トランザクション内で保存した画像は、ロールバック時に削除を試みる。
     *
     * @throws InvalidBase64ImageException
     * @throws RuntimeException
     */
    public function upload(string $base64EncodedImage): ImagePath;

    public function read(ImagePath $path): string;

    /** トランザクション中はコミット後に削除を試み、失敗時は例外を報告する。 */
    public function delete(ImagePath $path): void;
}
