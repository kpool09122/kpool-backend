<?php

declare(strict_types=1);

namespace Tests\Advertisement\Advertisement\Infrastructure\Query;

use DateTimeImmutable;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\TestWith;
use Source\Advertisement\Advertisement\Application\Exception\AdvertisementNotFoundException;
use Source\Advertisement\Advertisement\Application\UseCase\Query\GetAdvertisement\GetAdvertisementInput;
use Source\Advertisement\Advertisement\Application\UseCase\Query\GetAdvertisement\GetAdvertisementInterface;
use Source\Advertisement\Advertisement\Domain\Entity\Advertisement;
use Source\Advertisement\Advertisement\Domain\Repository\AdvertisementRepositoryInterface;
use Source\Advertisement\Advertisement\Domain\ValueObject\AdvertisementIdentifier;
use Source\Advertisement\Advertisement\Domain\ValueObject\AdvertisementStatus;
use Source\Advertisement\Image\Domain\Entity\Image;
use Source\Advertisement\Image\Domain\Repository\ImageRepositoryInterface;
use Source\Advertisement\Image\Domain\ValueObject\ImageIdentifier;
use Source\Advertisement\Principal\Domain\Entity\Role;
use Source\Advertisement\Principal\Domain\ValueObject\PrincipalIdentifier;
use Source\Advertisement\Shared\Domain\Exception\UnauthorizedException;
use Source\Shared\Domain\ValueObject\ImagePath;
use Source\Shared\Domain\ValueObject\WikiIdentifier;
use Tests\Helper\AdvertisementImageTestData;
use Tests\Helper\AdvertisementPersistenceTestData;
use Tests\Helper\CreateWiki;
use Tests\Helper\StrTestHelper;
use Tests\TestCase;

#[Group('useDb')]
class GetAdvertisementTest extends TestCase
{
    public function testReturnsStoredUnpublishedSettingsForAnotherMemberOfTheSameCorporation(): void
    {
        $data = AdvertisementImageTestData::create();
        $advertisement = $this->saveAdvertisement($data);
        DB::table('advertisements')->where('id', (string) $advertisement->advertisementIdentifier())->update(['mobile_image_id' => null]);
        $viewer = AdvertisementImageTestData::create(account: $data->account);
        $result = $this->app()->make(GetAdvertisementInterface::class)->process(new GetAdvertisementInput($viewer->account, $viewer->principal, $advertisement->advertisementIdentifier()));

        self::assertSame([
            'advertisementIdentifier' => (string) $advertisement->advertisementIdentifier(),
            'wikiIdentifier' => (string) $advertisement->wikiIdentifier(),
            'wikiName' => '채영',
            'imageIdentifier' => (string) $advertisement->creative()->imageIdentifier(),
            'imageUrl' => '/api/v1/advertisement/images/' . $advertisement->creative()->imageIdentifier(),
            'mobileImageIdentifier' => (string) $advertisement->creative()->imageIdentifier(),
            'mobileImageUrl' => '/api/v1/advertisement/images/' . $advertisement->creative()->imageIdentifier(),
            'destinationUrl' => 'https://example.com/advertisement?campaign=1',
            'cpc' => 25,
            'budget' => 10000,
            'startsAt' => '2026-12-19T12:34:56+00:00',
            'endsAt' => '2027-01-08T12:34:56+00:00',
            'autoRenew' => true,
            'status' => 'unpublished',
        ], $result->toArray());
    }

    #[TestWith(['unpublished', false])]
    #[TestWith(['active', true])]
    #[TestWith(['stopped', false])]
    public function testEveryStatusAndAutoRenewValueAreReadWithoutFiltering(string $status, bool $renew): void
    {
        $data = AdvertisementImageTestData::create();
        $advertisement = $this->saveAdvertisement($data, AdvertisementStatus::from($status), $renew);
        $result = $this->app()->make(GetAdvertisementInterface::class)->process(new GetAdvertisementInput($data->account, $data->principal, $advertisement->advertisementIdentifier()));
        self::assertSame($status, $result->status);
        self::assertSame($renew, $result->autoRenew);
    }

    public function testMissingAdvertisementIsNotFound(): void
    {
        $data = AdvertisementImageTestData::create();
        $this->expectException(AdvertisementNotFoundException::class);
        $this->app()->make(GetAdvertisementInterface::class)->process(new GetAdvertisementInput($data->account, $data->principal, new AdvertisementIdentifier(StrTestHelper::generateUuid())));
    }

    public function testOtherCorporationsAdvertisementIsNotFoundEvenWithReadPermission(): void
    {
        $data = AdvertisementImageTestData::create();
        $other = AdvertisementImageTestData::create();
        $advertisement = $this->saveAdvertisement($other);
        $this->expectException(AdvertisementNotFoundException::class);
        $this->app()->make(GetAdvertisementInterface::class)->process(new GetAdvertisementInput($data->account, $data->principal, $advertisement->advertisementIdentifier()));
    }

    public function testSameQueryInstanceReloadsReadPermissionAndHonorsExplicitDeny(): void
    {
        $data = AdvertisementImageTestData::create();
        $advertisement = $this->saveAdvertisement($data);
        $input = new GetAdvertisementInput($data->account, $data->principal, $advertisement->advertisementIdentifier());
        $query = $this->app()->make(GetAdvertisementInterface::class);
        self::assertSame($query, $this->app()->make(GetAdvertisementInterface::class));
        DB::table('advertisement_policies')->whereIn('name', ['ADVERTISEMENT_CREATE', 'IMAGE_READ'])->update(['statements' => '[]']);
        self::assertSame((string) $advertisement->advertisementIdentifier(), $query->process($input)->advertisementIdentifier);
        DB::table('advertisement_policies')->where('name', 'ADVERTISEMENT_READ')->update(['statements' => '[]']);

        try {
            $query->process($input);
            self::fail('The read permission must not be cached.');
        } catch (UnauthorizedException) {
            $this->addToAssertionCount(1);
        }
        $statements = [
            ['effect' => 'allow', 'actions' => ['advertisement_read'], 'resource_types' => ['advertisement'], 'condition' => null],
            ['effect' => 'deny', 'actions' => ['advertisement_read'], 'resource_types' => ['advertisement'], 'condition' => null],
        ];
        DB::table('advertisement_policies')->where('name', 'ADVERTISEMENT_READ')->update(['statements' => json_encode($statements, JSON_THROW_ON_ERROR)]);
        $this->expectException(UnauthorizedException::class);
        $query->process($input);
    }

    #[TestWith([Role::OWNER])]
    #[TestWith([Role::GENERAL])]
    public function testNoReadGrantIsForbiddenBeforeAdvertisementLookup(string $role): void
    {
        $data = AdvertisementImageTestData::create($role);
        $this->expectException(UnauthorizedException::class);
        $this->app()->make(GetAdvertisementInterface::class)->process(new GetAdvertisementInput($data->account, $data->principal, new AdvertisementIdentifier(StrTestHelper::generateUuid())));
    }

    public function testInactiveAccountsAndPrincipalsAndMissingDirectMembershipAreRejectedFreshly(): void
    {
        $data = AdvertisementImageTestData::create();
        $advertisement = $this->saveAdvertisement($data);
        $input = new GetAdvertisementInput($data->account, $data->principal, $advertisement->advertisementIdentifier());
        $query = $this->app()->make(GetAdvertisementInterface::class);
        self::assertSame('unpublished', $query->process($input)->status);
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
                $query->process($input);
                self::fail('The operator must remain active in a corporation.');
            } catch (UnauthorizedException) {
                $this->addToAssertionCount(1);
            }
            DB::table($table)->where($key, $id)->update([$field => $field === 'type' ? 'corporation' : 'active']);
        }
        DB::table('account_principal_group_memberships')->delete();
        $this->expectException(UnauthorizedException::class);
        $query->process($input);
    }

    public function testMissingAndForeignPrincipalsCannotUseTheSelectedAccountsPermission(): void
    {
        $data = AdvertisementImageTestData::create();
        $other = AdvertisementImageTestData::create();
        $advertisement = $this->saveAdvertisement($data);
        $query = $this->app()->make(GetAdvertisementInterface::class);
        foreach ([new PrincipalIdentifier(StrTestHelper::generateUuid()), $other->principal] as $principal) {
            try {
                $query->process(new GetAdvertisementInput($data->account, $principal, $advertisement->advertisementIdentifier()));
                self::fail('The executing principal must belong to the selected account.');
            } catch (UnauthorizedException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    private function saveAdvertisement(AdvertisementImageTestData $data, AdvertisementStatus $status = AdvertisementStatus::UNPUBLISHED, bool $renew = true): Advertisement
    {
        $wiki = new WikiIdentifier(StrTestHelper::generateUuid());
        CreateWiki::create((string) $wiki, 'talent', ['slug' => 'detail-' . $wiki]);
        $image = new Image(new ImageIdentifier(StrTestHelper::generateUuid()), $data->account, new ImagePath('images/ad.webp'), $data->principal, new DateTimeImmutable());
        $this->app()->make(ImageRepositoryInterface::class)->save($image);
        $advertisement = new Advertisement(new AdvertisementIdentifier(StrTestHelper::generateUuid()), $data->account, $wiki, AdvertisementPersistenceTestData::creative($image), AdvertisementPersistenceTestData::terms(renew: $renew), $status);
        $this->app()->make(AdvertisementRepositoryInterface::class)->save($advertisement);

        return $advertisement;
    }
}
