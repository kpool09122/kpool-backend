<?php

declare(strict_types=1);

namespace Tests\Advertisement\Image\Infrastructure\Query;

use DateTimeImmutable;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Group;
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
        self::assertSame([], $query->process($input)->toArray()['images']);
        $statements = json_encode([
            ['effect' => 'allow', 'actions' => ['image_read'], 'resource_types' => ['image'], 'condition' => null],
            ['effect' => 'deny', 'actions' => ['image_read'], 'resource_types' => ['image'], 'condition' => null],
        ], JSON_THROW_ON_ERROR);
        DB::table('advertisement_policies')->where('name', 'IMAGE_READ')->update(['statements' => $statements]);
        $this->expectException(UnauthorizedException::class);
        $query->process($input);
    }

    public function testStablePagingAndAccountIsolation(): void
    {
        $data = AdvertisementImageTestData::create();
        $other = AdvertisementImageTestData::create();
        $repository = $this->app()->make(ImageRepositoryInterface::class);
        $ids = [];
        foreach ([$data, $data, $data, $other] as $owner) {
            $id = StrTestHelper::generateUuid();
            $repository->save(new Image(new ImageIdentifier($id), $owner->account, new ImagePath('images/' . $id . '.webp'), $owner->principal, new DateTimeImmutable('2026-01-01')));
            if ($owner === $data) {
                $ids[] = $id;
            }
        }
        rsort($ids);
        $query = $this->app()->make(ListImagesInterface::class);
        $first = $query->process(new ListImagesInput($data->account, $data->principal, 1, 2))->toArray();
        $last = $query->process(new ListImagesInput($data->account, $data->principal, 2, 2))->toArray();
        self::assertSame(array_slice($ids, 0, 2), array_column($first['images'], 'imageIdentifier'));
        self::assertSame([$ids[2]], array_column($last['images'], 'imageIdentifier'));
        self::assertSame(['currentPage' => 1, 'lastPage' => 2, 'total' => 3, 'perPage' => 2], $first['pagination']);
        self::assertArrayNotHasKey('imagePath', $first['images'][0]);
        self::assertSame([], $query->process(new ListImagesInput($data->account, $data->principal, 3, 2))->toArray()['images']);

        try {
            $query->process(new ListImagesInput($other->account, $data->principal));
            self::fail('Foreign account must fail.');
        } catch (UnauthorizedException) {
            $this->addToAssertionCount(1);
        }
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
}
