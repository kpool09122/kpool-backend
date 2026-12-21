<?php

declare(strict_types=1);

namespace Tests\Advertisement\Image\Infrastructure\Query;

use DateTimeImmutable;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\TestWith;
use Source\Advertisement\Image\Application\UseCase\Query\ListImages\ListImagesInput;
use Source\Advertisement\Image\Application\UseCase\Query\ListImages\ListImagesInterface;
use Source\Advertisement\Image\Domain\Entity\Image;
use Source\Advertisement\Image\Domain\Repository\ImageRepositoryInterface;
use Source\Advertisement\Image\Domain\ValueObject\ImageIdentifier;
use Source\Advertisement\Principal\Domain\Entity\Role;
use Source\Advertisement\Shared\Domain\Exception\UnauthorizedException;
use Source\Shared\Domain\ValueObject\ImagePath;
use Tests\Helper\AdvertisementImageTestData;
use Tests\Helper\StrTestHelper;
use Tests\TestCase;

#[Group('useDb')]
class ListImagesTest extends TestCase
{
    public function testReadAndUploadGrantsAreIndependentAndDenyOverridesAllow(): void
    {
        $data = AdvertisementImageTestData::create();
        $query = $this->app()->make(ListImagesInterface::class);
        $input = new ListImagesInput($data->account, $data->principal);
        DB::table('advertisement_policies')->where('name', 'IMAGE_UPLOAD')->update(['statements' => '[]']);
        self::assertSame(['images' => [], 'nextCursor' => null], $query->process($input)->toArray());
        $statements = json_encode([
            ['effect' => 'allow', 'actions' => ['image_read'], 'resource_types' => ['image'], 'condition' => null],
            ['effect' => 'deny', 'actions' => ['image_read'], 'resource_types' => ['image'], 'condition' => null],
        ], JSON_THROW_ON_ERROR);
        DB::table('advertisement_policies')->where('name', 'IMAGE_READ')->update(['statements' => $statements]);
        $this->expectException(UnauthorizedException::class);
        $query->process($input);
    }

    public function testCursorKeepsStableOrderAcrossNewUploadsAndIsolatesAccounts(): void
    {
        $data = AdvertisementImageTestData::create();
        $other = AdvertisementImageTestData::create();
        $uploadedAt = new DateTimeImmutable('2026-01-02 10:15:30');
        $ids = [
            $this->saveImage($data, $uploadedAt),
            $this->saveImage($data, $uploadedAt),
            $this->saveImage($data, $uploadedAt),
        ];
        rsort($ids);
        $older = $this->saveImage($data, $uploadedAt->modify('-1 second'));
        $this->saveImage($other, $uploadedAt->modify('+1 second'));
        $query = $this->app()->make(ListImagesInterface::class);
        $first = $query->process(new ListImagesInput($data->account, $data->principal, perPage: 2))->toArray();
        self::assertSame(array_slice($ids, 0, 2), array_column($first['images'], 'imageIdentifier'));
        self::assertNotNull($first['nextCursor']);
        self::assertArrayNotHasKey('imagePath', $first['images'][0]);

        $this->saveImage($data, $uploadedAt->modify('+2 seconds'));
        $last = $query->process(new ListImagesInput($data->account, $data->principal, $first['nextCursor'], 2))->toArray();
        self::assertSame([$ids[2], $older], array_column($last['images'], 'imageIdentifier'));
        self::assertNull($last['nextCursor']);

        $this->expectException(UnauthorizedException::class);
        $query->process(new ListImagesInput($other->account, $data->principal, $first['nextCursor'], 2));
    }

    #[TestWith([0])]
    #[TestWith([101])]
    public function testRejectsInvalidPageSize(int $perPage): void
    {
        $data = AdvertisementImageTestData::create();
        $query = $this->app()->make(ListImagesInterface::class);

        $this->expectException(InvalidArgumentException::class);
        $query->process(new ListImagesInput($data->account, $data->principal, perPage: $perPage));
    }

    public function testFreshAuthorizationRejectsOwnerGeneralAndStoppedMemberships(): void
    {
        $query = $this->app()->make(ListImagesInterface::class);
        foreach ([Role::OWNER, Role::GENERAL] as $role) {
            $data = AdvertisementImageTestData::create($role);

            try {
                $query->process(new ListImagesInput($data->account, $data->principal));
                self::fail('Grant required.');
            } catch (UnauthorizedException) {
                $this->addToAssertionCount(1);
            }
        }
        $data = AdvertisementImageTestData::create();
        $input = new ListImagesInput($data->account, $data->principal);
        self::assertSame([], $query->process($input)->toArray()['images']);
        foreach (['suspended', 'forced_stop'] as $status) {
            DB::table('advertisement_principals')->where('id', (string) $data->principal)->update(['status' => $status]);

            try {
                $query->process($input);
                self::fail('Stopped Principal must fail.');
            } catch (UnauthorizedException) {
                $this->addToAssertionCount(1);
            }
        }
        DB::table('advertisement_principals')->where('id', (string) $data->principal)->update(['status' => 'active']);
        DB::table('accounts')->where('id', (string) $data->account)->update(['status' => 'suspended']);
        $this->expectException(UnauthorizedException::class);
        $query->process($input);
    }

    private function saveImage(AdvertisementImageTestData $owner, DateTimeImmutable $uploadedAt): string
    {
        $id = StrTestHelper::generateUuid();
        $this->app()->make(ImageRepositoryInterface::class)->save(new Image(
            new ImageIdentifier($id),
            $owner->account,
            new ImagePath('images/' . $id . '.webp'),
            $owner->principal,
            $uploadedAt,
        ));

        return $id;
    }
}
