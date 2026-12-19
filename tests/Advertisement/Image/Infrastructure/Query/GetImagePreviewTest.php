<?php

declare(strict_types=1);

namespace Tests\Advertisement\Image\Infrastructure\Query;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\Group;
use Source\Advertisement\Image\Application\Exception\ImageNotFoundException;
use Source\Advertisement\Image\Application\UseCase\Command\UploadImage\UploadImageInput;
use Source\Advertisement\Image\Application\UseCase\Command\UploadImage\UploadImageInterface;
use Source\Advertisement\Image\Application\UseCase\Command\UploadImage\UploadImageOutput;
use Source\Advertisement\Image\Application\UseCase\Query\GetImagePreview\GetImagePreviewInput;
use Source\Advertisement\Image\Application\UseCase\Query\GetImagePreview\GetImagePreviewInterface;
use Source\Advertisement\Principal\Domain\Entity\Role;
use Source\Advertisement\Shared\Domain\Exception\UnauthorizedException;
use Tests\Helper\AdvertisementImageTestData;
use Tests\TestCase;

#[Group('useDb')]
class GetImagePreviewTest extends TestCase
{
    public function testPreviewRequiresCurrentPermissionAndSameAccount(): void
    {
        Storage::fake('advertisement-images');
        $data = AdvertisementImageTestData::create();
        $other = AdvertisementImageTestData::create();
        $output = new UploadImageOutput();
        $this->app()->make(UploadImageInterface::class)->process(new UploadImageInput($data->account, $data->principal, AdvertisementImageTestData::encodedImage()), $output);
        $image = $output->image();
        self::assertNotNull($image);
        $viewer = AdvertisementImageTestData::create(Role::ADMINISTRATOR, $data->account);
        $query = $this->app()->make(GetImagePreviewInterface::class);
        self::assertSame(Storage::disk('advertisement-images')->get((string) $image->imagePath()), $query->process(new GetImagePreviewInput($viewer->account, $viewer->principal, $image->imageIdentifier()))->bytes);
        $input = new GetImagePreviewInput($data->account, $data->principal, $image->imageIdentifier());
        self::assertSame(Storage::disk('advertisement-images')->get((string) $image->imagePath()), $query->process($input)->bytes);

        try {
            $query->process(new GetImagePreviewInput($other->account, $other->principal, $image->imageIdentifier()));
            self::fail('Foreign image must be hidden.');
        } catch (ImageNotFoundException) {
            $this->addToAssertionCount(1);
        }
        DB::table('advertisement_principal_group_memberships')->where('principal_id', (string) $data->principal)->delete();
        $this->expectException(UnauthorizedException::class);
        $query->process($input);
    }
}
