<?php

declare(strict_types=1);

namespace Tests\Advertisement\Advertisement\Infrastructure\Query;

use Database\Seeders\AdvertisementAuthorizationSeeder;
use DateTimeImmutable;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\TestWith;
use Source\Advertisement\Advertisement\Application\UseCase\Query\ListAdvertisements\ListAdvertisementsInput;
use Source\Advertisement\Advertisement\Application\UseCase\Query\ListAdvertisements\ListAdvertisementsInterface;
use Source\Advertisement\Advertisement\Application\UseCase\Query\ListAdvertisements\ListAdvertisementsOutput;
use Source\Advertisement\Advertisement\Domain\Entity\Advertisement;
use Source\Advertisement\Advertisement\Domain\Repository\AdvertisementRepositoryInterface;
use Source\Advertisement\Advertisement\Domain\ValueObject\AdvertisementIdentifier;
use Source\Advertisement\Advertisement\Domain\ValueObject\AdvertisementStatus;
use Source\Advertisement\Image\Domain\Entity\Image;
use Source\Advertisement\Image\Domain\Repository\ImageRepositoryInterface;
use Source\Advertisement\Image\Domain\ValueObject\ImageIdentifier;
use Source\Advertisement\Principal\Application\UseCase\Query\GetCurrentPrincipal\GetCurrentPrincipalInput;
use Source\Advertisement\Principal\Application\UseCase\Query\GetCurrentPrincipal\GetCurrentPrincipalInterface;
use Source\Advertisement\Principal\Domain\Entity\Role;
use Source\Advertisement\Principal\Domain\ValueObject\PrincipalIdentifier;
use Source\Advertisement\Shared\Domain\Exception\UnauthorizedException;
use Source\Shared\Domain\Support\TypedValue;
use Source\Shared\Domain\ValueObject\IdentityIdentifier;
use Source\Shared\Domain\ValueObject\ImagePath;
use Source\Shared\Domain\ValueObject\WikiIdentifier;
use Tests\Helper\AdvertisementImageTestData;
use Tests\Helper\AdvertisementPersistenceTestData;
use Tests\Helper\CreateWiki;
use Tests\Helper\StrTestHelper;
use Tests\TestCase;

#[Group('useDb')]
class ListAdvertisementsTest extends TestCase
{
    public function testStableIdentifierOrderPagesAllStatusesAndScopesToTheAccount(): void
    {
        $data = AdvertisementImageTestData::create();
        $other = AdvertisementImageTestData::create();
        $ids = [];
        foreach (AdvertisementStatus::cases() as $status) {
            $ids[] = $this->saveAdvertisement($data, $status);
        }
        rsort($ids);
        $this->saveAdvertisement($other, AdvertisementStatus::UNPUBLISHED);
        $query = $this->app()->make(ListAdvertisementsInterface::class);
        $output = new ListAdvertisementsOutput();
        $query->process(new ListAdvertisementsInput($data->account, $data->principal, perPage: 2), $output);
        $first = $output->toArray();
        self::assertSame(array_slice($ids, 0, 2), array_column($first['advertisements'], 'advertisementIdentifier'));
        self::assertNotNull($first['nextCursor']);
        $this->saveAdvertisement($data, AdvertisementStatus::UNPUBLISHED);
        $query->process(new ListAdvertisementsInput($data->account, $data->principal, $first['nextCursor'], 2), $output);
        $last = $output->toArray();
        self::assertSame([$ids[2]], array_column($last['advertisements'], 'advertisementIdentifier'));
        self::assertNull($last['nextCursor']);
        $query->process(new ListAdvertisementsInput($data->account, $data->principal), $output);
        $all = $output->toArray();
        self::assertCount(4, $all['advertisements']);
        self::assertEqualsCanonicalizing(['unpublished', 'unpublished', 'active', 'stopped'], array_column($all['advertisements'], 'status'));
        $row = $all['advertisements'][0];
        $stored = DB::table('advertisements')->where('id', $row['advertisementIdentifier'])->sole();
        self::assertSame([
            'advertisementIdentifier' => $stored->id,
            'wikiIdentifier' => $stored->wiki_id,
            'wikiName' => '채영',
            'imageIdentifier' => $stored->image_id,
            'imageUrl' => '/api/v1/advertisement/images/' . TypedValue::string($stored->image_id),
            'mobileImageIdentifier' => $stored->mobile_image_id,
            'mobileImageUrl' => '/api/v1/advertisement/images/' . TypedValue::string($stored->mobile_image_id),
            'cpc' => 25,
            'budget' => 10000,
            'startsAt' => '2026-12-19T12:34:56+00:00',
            'endsAt' => '2027-01-08T12:34:56+00:00',
            'status' => 'unpublished',
        ], $row);
        $this->expectException(UnauthorizedException::class);
        $query->process(new ListAdvertisementsInput($other->account, $data->principal, $first['nextCursor'], 2), $output);
    }

    public function testSingleItemPageIncludesUnpublishedAdvertisementWithoutNextCursor(): void
    {
        $data = AdvertisementImageTestData::create();
        $id = $this->saveAdvertisement($data, AdvertisementStatus::UNPUBLISHED);
        $query = $this->app()->make(ListAdvertisementsInterface::class);
        $output = new ListAdvertisementsOutput();
        $query->process(new ListAdvertisementsInput($data->account, $data->principal, perPage: 1), $output);
        $single = $output->toArray();
        self::assertSame([$id], array_column($single['advertisements'], 'advertisementIdentifier'));
        self::assertSame('unpublished', $single['advertisements'][0]['status']);
        self::assertNull($single['nextCursor']);
    }

    #[TestWith([0])]
    #[TestWith([101])]
    public function testRejectsInvalidPageSize(int $perPage): void
    {
        $data = AdvertisementImageTestData::create();
        $this->expectException(InvalidArgumentException::class);
        $this->app()->make(ListAdvertisementsInterface::class)->process(new ListAdvertisementsInput($data->account, $data->principal, perPage: $perPage), new ListAdvertisementsOutput());
    }

    public function testUndecodableCursorReturnsFirstPage(): void
    {
        $data = AdvertisementImageTestData::create();
        $this->saveAdvertisement($data, AdvertisementStatus::UNPUBLISHED);
        $this->saveAdvertisement($data, AdvertisementStatus::ACTIVE);
        $query = $this->app()->make(ListAdvertisementsInterface::class);
        $firstPage = new ListAdvertisementsOutput();
        $query->process(new ListAdvertisementsInput($data->account, $data->principal, perPage: 1), $firstPage);

        $output = new ListAdvertisementsOutput();
        $query->process(new ListAdvertisementsInput($data->account, $data->principal, 'not-a-cursor', 1), $output);

        self::assertSame($firstPage->toArray(), $output->toArray());
    }

    public function testAuthorizationIsFreshAndReadGrantIsIndependentFromCreate(): void
    {
        $data = AdvertisementImageTestData::create();
        $query = $this->app()->make(ListAdvertisementsInterface::class);
        $output = new ListAdvertisementsOutput();
        $input = new ListAdvertisementsInput($data->account, $data->principal);
        DB::table('advertisement_policies')->where('name', 'ADVERTISEMENT_CREATE')->update(['statements' => '[]']);
        $query->process($input, $output);
        self::assertSame([], $output->toArray()['advertisements']);
        DB::table('advertisement_policies')->where('name', 'ADVERTISEMENT_READ')->update(['statements' => '[]']);

        try {
            $query->process($input, $output);
            self::fail('An explicit read grant is required.');
        } catch (UnauthorizedException) {
            $this->addToAssertionCount(1);
        }
        $statements = [
            ['effect' => 'allow', 'actions' => ['advertisement_read'], 'resource_types' => ['advertisement'], 'condition' => null],
            ['effect' => 'deny', 'actions' => ['advertisement_read'], 'resource_types' => ['advertisement'], 'condition' => null],
        ];
        DB::table('advertisement_policies')->where('name', 'ADVERTISEMENT_READ')->update(['statements' => json_encode($statements, JSON_THROW_ON_ERROR)]);
        $this->expectException(UnauthorizedException::class);
        $query->process($input, $output);
    }

    public function testRejectsInactiveMissingForeignOwnerAndGeneralSubjects(): void
    {
        $data = AdvertisementImageTestData::create();
        $other = AdvertisementImageTestData::create();
        $query = $this->app()->make(ListAdvertisementsInterface::class);
        $output = new ListAdvertisementsOutput();
        $input = new ListAdvertisementsInput($data->account, $data->principal);
        $query->process($input, $output);
        self::assertSame([], $output->toArray()['advertisements']);
        foreach ([
            ['advertisement_principals', 'id', (string) $data->principal, 'status', 'suspended'],
            ['advertisement_principals', 'id', (string) $data->principal, 'status', 'forced_stop'],
            ['account_principals', 'account_id', (string) $data->account, 'status', 'suspended'],
            ['account_principals', 'account_id', (string) $data->account, 'status', 'forced_stop'],
            ['accounts', 'id', (string) $data->account, 'status', 'suspended'],
            ['accounts', 'id', (string) $data->account, 'status', 'forced_stop'],
            ['accounts', 'id', (string) $data->account, 'type', 'individual'],
        ] as [$table, $key, $id, $field, $value]) {
            DB::table($table)->where($key, $id)->update([$field => $value]);

            try {
                $query->process($input, $output);
                self::fail('Inactive or individual Account must be rejected.');
            } catch (UnauthorizedException) {
                $this->addToAssertionCount(1);
            }
            DB::table($table)->where($key, $id)->update([$field => $field === 'type' ? 'corporation' : 'active']);
        }
        foreach ([new PrincipalIdentifier(StrTestHelper::generateUuid()), $other->principal, AdvertisementImageTestData::create(Role::OWNER, $data->account)->principal, AdvertisementImageTestData::create(Role::GENERAL, $data->account)->principal] as $principal) {
            try {
                $query->process(new ListAdvertisementsInput($data->account, $principal), $output);
                self::fail('Fresh read permission in the selected account is required.');
            } catch (UnauthorizedException) {
                $this->addToAssertionCount(1);
            }
        }
        DB::table('account_principal_group_memberships')->delete();
        $this->expectException(UnauthorizedException::class);
        $query->process($input, $output);
    }

    public function testReseedingIsIdempotentAndSnapshotExposesReadOnlyForAdministrator(): void
    {
        foreach ([Role::ADMINISTRATOR, Role::OWNER, Role::GENERAL] as $role) {
            $data = AdvertisementImageTestData::create($role);
            $this->app()->make(AdvertisementAuthorizationSeeder::class)->run();
            $this->app()->make(AdvertisementAuthorizationSeeder::class)->run();
            $identity = new IdentityIdentifier(TypedValue::string(DB::table('advertisement_principals')->where('id', (string) $data->principal)->soleValue('identity_id')));
            $result = $this->app()->make(GetCurrentPrincipalInterface::class)->process(new GetCurrentPrincipalInput($identity, $data->account))->toArray();
            $actions = [];
            foreach ($result['policies'] as $policy) {
                foreach ($policy['statements'] as $statement) {
                    array_push($actions, ...$statement['actions']);
                    if (in_array('advertisement_read', $statement['actions'], true)) {
                        self::assertSame(['advertisement'], $statement['resourceTypes']);
                    }
                }
            }
            self::assertSame($role === Role::ADMINISTRATOR, in_array('advertisement_read', $actions, true));
        }
        self::assertSame(1, DB::table('advertisement_policies')->where('name', 'ADVERTISEMENT_READ')->count());
    }

    private function saveAdvertisement(AdvertisementImageTestData $data, AdvertisementStatus $status): string
    {
        $wiki = new WikiIdentifier(StrTestHelper::generateUuid());
        CreateWiki::create((string) $wiki, 'talent', ['slug' => 'list-' . $wiki]);
        $image = new Image(new ImageIdentifier(StrTestHelper::generateUuid()), $data->account, new ImagePath('images/ad.webp'), $data->principal, new DateTimeImmutable());
        $this->app()->make(ImageRepositoryInterface::class)->save($image);
        $id = StrTestHelper::generateUuid();
        $this->app()->make(AdvertisementRepositoryInterface::class)->save(new Advertisement(new AdvertisementIdentifier($id), $data->account, $wiki, AdvertisementPersistenceTestData::creative($image), AdvertisementPersistenceTestData::terms(), $status));

        return $id;
    }

    public function testPageLimitsAndExactBoundaryHaveNoExtraPage(): void
    {
        $data = AdvertisementImageTestData::create();
        $this->saveAdvertisement($data, AdvertisementStatus::UNPUBLISHED);
        $this->saveAdvertisement($data, AdvertisementStatus::ACTIVE);
        $query = $this->app()->make(ListAdvertisementsInterface::class);
        $output = new ListAdvertisementsOutput();
        foreach ([2, 20, 100] as $perPage) {
            $query->process(new ListAdvertisementsInput($data->account, $data->principal, perPage: $perPage), $output);
            $page = $output->toArray();
            self::assertCount(2, $page['advertisements']);
            self::assertNull($page['nextCursor']);
        }
        $query->process(new ListAdvertisementsInput($data->account, $data->principal, perPage: 1), $output);
        $first = $output->toArray();
        self::assertNotNull($first['nextCursor']);
        $query->process(new ListAdvertisementsInput($data->account, $data->principal, $first['nextCursor'], 1), $output);
        $last = $output->toArray();
        self::assertCount(1, $last['advertisements']);
        self::assertNull($last['nextCursor']);
        self::assertNotSame($first['advertisements'][0]['advertisementIdentifier'], $last['advertisements'][0]['advertisementIdentifier']);
    }

    public function testEmptyPage(): void
    {
        $data = AdvertisementImageTestData::create();
        $query = $this->app()->make(ListAdvertisementsInterface::class);
        $output = new ListAdvertisementsOutput();
        $query->process(new ListAdvertisementsInput($data->account, $data->principal), $output);
        self::assertSame(['advertisements' => [], 'nextCursor' => null], $output->toArray());
    }
}
