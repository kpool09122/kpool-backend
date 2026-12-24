<?php

declare(strict_types=1);

namespace Tests\Advertisement\Advertisement\Application\UseCase\Command\DeleteAdvertisement;

use DateTimeImmutable;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\TestWith;
use RuntimeException;
use Source\Advertisement\Advertisement\Application\Exception\AdvertisementNotFoundException;
use Source\Advertisement\Advertisement\Application\UseCase\Command\DeleteAdvertisement\DeleteAdvertisementInput;
use Source\Advertisement\Advertisement\Application\UseCase\Command\DeleteAdvertisement\DeleteAdvertisementInterface;
use Source\Advertisement\Advertisement\Application\UseCase\Query\GetAdvertisement\GetAdvertisementInput;
use Source\Advertisement\Advertisement\Application\UseCase\Query\GetAdvertisement\GetAdvertisementInterface;
use Source\Advertisement\Advertisement\Application\UseCase\Query\ListAdvertisements\ListAdvertisementsInput;
use Source\Advertisement\Advertisement\Application\UseCase\Query\ListAdvertisements\ListAdvertisementsInterface;
use Source\Advertisement\Advertisement\Application\UseCase\Query\ListAdvertisements\ListAdvertisementsOutput;
use Source\Advertisement\Advertisement\Domain\Entity\Advertisement;
use Source\Advertisement\Advertisement\Domain\Exception\AdvertisementDeletionUnavailableException;
use Source\Advertisement\Advertisement\Domain\Repository\AdvertisementRepositoryInterface;
use Source\Advertisement\Advertisement\Domain\ValueObject\AdvertisementIdentifier;
use Source\Advertisement\Advertisement\Domain\ValueObject\AdvertisementStatus;
use Source\Advertisement\AdvertisementRequest\Domain\Entity\AdvertisementRequest;
use Source\Advertisement\AdvertisementRequest\Domain\Repository\AdvertisementRequestRepositoryInterface;
use Source\Advertisement\AdvertisementRequest\Domain\ValueObject\AdvertisementRequestIdentifier;
use Source\Advertisement\AdvertisementRequest\Domain\ValueObject\AdvertisementRequestStatus;
use Source\Advertisement\AdvertisementRequest\Domain\ValueObject\RejectionReason;
use Source\Advertisement\Image\Application\UseCase\Query\ListImages\ListImagesInput;
use Source\Advertisement\Image\Application\UseCase\Query\ListImages\ListImagesInterface;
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
use Tests\Advertisement\Support\AdvertisementFixture as Fixture;
use Tests\Helper\AdvertisementImageTestData;
use Tests\Helper\CreateWiki;
use Tests\Helper\StrTestHelper;
use Tests\TestCase;

#[Group('useDb')]
class DeleteAdvertisementTest extends TestCase
{
    public function testDeletesUnpublishedAdvertisementAndRetainsImages(): void
    {
        $data = AdvertisementImageTestData::create();
        $advertisement = $this->saveAdvertisement($data);
        DB::transaction(fn () => $this->app()->make(DeleteAdvertisementInterface::class)->process(new DeleteAdvertisementInput($data->account, $data->principal, $advertisement->advertisementIdentifier())));
        self::assertNull($this->app()->make(AdvertisementRepositoryInterface::class)->findById($advertisement->advertisementIdentifier()));
        $this->assertDatabaseCount('advertisement_images', 1);
        $this->assertDatabaseCount('advertisement_requests', 0);
        $list = new ListAdvertisementsOutput();
        $this->app()->make(ListAdvertisementsInterface::class)->process(new ListAdvertisementsInput($data->account, $data->principal), $list);
        self::assertSame([], $list->toArray()['advertisements']);
        self::assertCount(1, $this->app()->make(ListImagesInterface::class)->process(new ListImagesInput($data->account, $data->principal))->toArray()['images']);
        $this->expectException(AdvertisementNotFoundException::class);
        $this->app()->make(GetAdvertisementInterface::class)->process(new GetAdvertisementInput($data->account, $data->principal, $advertisement->advertisementIdentifier()));
    }

    public function testMissingAndForeignAdvertisementsAreNotFound(): void
    {
        $data = AdvertisementImageTestData::create();
        $other = AdvertisementImageTestData::create();
        $foreign = $this->saveAdvertisement($other);
        foreach ([new AdvertisementIdentifier(StrTestHelper::generateUuid()), $foreign->advertisementIdentifier()] as $id) {
            try {
                $this->app()->make(DeleteAdvertisementInterface::class)->process(new DeleteAdvertisementInput($data->account, $data->principal, $id));
                self::fail('Foreign and missing advertisements must be hidden.');
            } catch (AdvertisementNotFoundException) {
                self::assertEquals($foreign, $this->app()->make(AdvertisementRepositoryInterface::class)->findById($foreign->advertisementIdentifier()));
            }
        }
    }

    public function testInactiveAndForeignSubjectsAndRemovedMembershipCannotDelete(): void
    {
        $data = AdvertisementImageTestData::create();
        $advertisement = $this->saveAdvertisement($data);
        $useCase = $this->app()->make(DeleteAdvertisementInterface::class);
        $input = new DeleteAdvertisementInput($data->account, $data->principal, $advertisement->advertisementIdentifier());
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
                $useCase->process($input);
                self::fail('Inactive subjects must not delete.');
            } catch (UnauthorizedException) {
                self::assertEquals($advertisement, $this->app()->make(AdvertisementRepositoryInterface::class)->findById($advertisement->advertisementIdentifier()));
            }
            DB::table($table)->where($key, $id)->update([$field => $field === 'type' ? 'corporation' : 'active']);
        }
        foreach ([new PrincipalIdentifier(StrTestHelper::generateUuid()), AdvertisementImageTestData::create()->principal, AdvertisementImageTestData::create(Role::OWNER, $data->account)->principal, AdvertisementImageTestData::create(Role::GENERAL, $data->account)->principal] as $principal) {
            try {
                $useCase->process(new DeleteAdvertisementInput($data->account, $principal, $advertisement->advertisementIdentifier()));
                self::fail('The executing principal needs delete permission in the selected account.');
            } catch (UnauthorizedException) {
                self::assertEquals($advertisement, $this->app()->make(AdvertisementRepositoryInterface::class)->findById($advertisement->advertisementIdentifier()));
            }
        }
        DB::table('account_principal_group_memberships')->delete();
        $this->expectException(UnauthorizedException::class);
        $useCase->process($input);
    }

    public function testPrincipalSnapshotExposesDeleteOnlyForAdministrator(): void
    {
        foreach ([Role::ADMINISTRATOR, Role::OWNER, Role::GENERAL] as $role) {
            $data = AdvertisementImageTestData::create($role);
            $identity = new IdentityIdentifier(TypedValue::string(DB::table('advertisement_principals')->where('id', (string) $data->principal)->soleValue('identity_id')));
            $snapshot = $this->app()->make(GetCurrentPrincipalInterface::class)->process(new GetCurrentPrincipalInput($identity, $data->account))->toArray();
            $actions = [];
            foreach ($snapshot['policies'] as $policy) {
                foreach ($policy['statements'] as $statement) {
                    array_push($actions, ...$statement['actions']);
                }
            }
            self::assertSame($role === Role::ADMINISTRATOR, in_array('advertisement_delete', $actions, true));
        }
    }

    #[TestWith(['active'])]
    #[TestWith(['stopped'])]
    public function testApprovedStatesCannotBeDeleted(string $status): void
    {
        $data = AdvertisementImageTestData::create();
        $advertisement = $this->saveAdvertisement($data, AdvertisementStatus::from($status));

        try {
            DB::transaction(fn () => $this->app()->make(DeleteAdvertisementInterface::class)->process(new DeleteAdvertisementInput($data->account, $data->principal, $advertisement->advertisementIdentifier())));
            self::fail('Only unpublished advertisements can be deleted.');
        } catch (AdvertisementDeletionUnavailableException) {
            self::assertEquals($advertisement, $this->app()->make(AdvertisementRepositoryInterface::class)->findById($advertisement->advertisementIdentifier()));
        }
    }

    #[TestWith(['pending'])]
    #[TestWith(['approved'])]
    #[TestWith(['rejected'])]
    public function testEveryRequestStatusPreventsDeletionAndPreservesHistory(string $status): void
    {
        $data = AdvertisementImageTestData::create();
        $advertisement = $this->saveAdvertisement($data);
        $request = new AdvertisementRequest(new AdvertisementRequestIdentifier(StrTestHelper::generateUuid()), $data->account, $data->principal, $advertisement->wikiIdentifier(), $advertisement->creative(), $advertisement->terms(), new DateTimeImmutable('2026-12-01'), $advertisement->advertisementIdentifier(), AdvertisementRequestStatus::PENDING, null, null, null);
        if ($status === 'approved') {
            $request->approve($data->principal, new DateTimeImmutable('2026-12-02'));
        } elseif ($status === 'rejected') {
            $request->reject($data->principal, new DateTimeImmutable('2026-12-02'), new RejectionReason('Rejected'));
        }
        $requestRepository = $this->app()->make(AdvertisementRequestRepositoryInterface::class);
        $requestRepository->save($request);

        try {
            DB::transaction(fn () => $this->app()->make(DeleteAdvertisementInterface::class)->process(new DeleteAdvertisementInput($data->account, $data->principal, $advertisement->advertisementIdentifier())));
            self::fail('All request references must block deletion.');
        } catch (AdvertisementDeletionUnavailableException) {
            self::assertEquals($advertisement, $this->app()->make(AdvertisementRepositoryInterface::class)->findById($advertisement->advertisementIdentifier()));
            self::assertEquals([$request], $requestRepository->findByAdvertisement($advertisement->advertisementIdentifier()));
            $this->assertDatabaseCount('advertisement_images', 1);
        }
    }

    public function testDeletePermissionIsIndependentAndReloadedOnTheSameSingleton(): void
    {
        $data = AdvertisementImageTestData::create();
        $advertisement = $this->saveAdvertisement($data);
        $useCase = $this->app()->make(DeleteAdvertisementInterface::class);
        $input = new DeleteAdvertisementInput($data->account, $data->principal, $advertisement->advertisementIdentifier());
        DB::table('advertisement_policies')->whereIn('name', ['ADVERTISEMENT_READ', 'ADVERTISEMENT_CREATE', 'ADVERTISEMENT_UPDATE', 'IMAGE_READ', 'IMAGE_DELETE'])->update(['statements' => '[]']);

        try {
            DB::transaction(function () use ($useCase, $input): void {
                $useCase->process($input);
                $this->assertDatabaseCount('advertisements', 0);

                throw new RuntimeException('after delete');
            });
        } catch (RuntimeException $e) {
            self::assertSame('after delete', $e->getMessage());
        }
        self::assertEquals($advertisement, $this->app()->make(AdvertisementRepositoryInterface::class)->findById($advertisement->advertisementIdentifier()));
        foreach ([[], [
            ['effect' => 'allow', 'actions' => ['advertisement_delete'], 'resource_types' => ['advertisement'], 'condition' => null],
            ['effect' => 'deny', 'actions' => ['advertisement_delete'], 'resource_types' => ['advertisement'], 'condition' => null],
        ]] as $statements) {
            DB::table('advertisement_policies')->where('name', 'ADVERTISEMENT_DELETE')->update(['statements' => json_encode($statements, JSON_THROW_ON_ERROR)]);

            try {
                $useCase->process($input);
                self::fail('Missing Allow and explicit Deny must reject after an allowed invocation.');
            } catch (UnauthorizedException) {
                self::assertEquals($advertisement, $this->app()->make(AdvertisementRepositoryInterface::class)->findById($advertisement->advertisementIdentifier()));
            }
        }
    }

    private function saveAdvertisement(AdvertisementImageTestData $data, AdvertisementStatus $status = AdvertisementStatus::UNPUBLISHED): Advertisement
    {
        $wiki = new WikiIdentifier(StrTestHelper::generateUuid());
        CreateWiki::create((string) $wiki, 'talent', ['slug' => 'delete-' . $wiki]);
        $this->app()->make(ImageRepositoryInterface::class)->save(new Image(new ImageIdentifier(Fixture::id()), $data->account, new ImagePath('images/ad.webp'), $data->principal, new DateTimeImmutable()));
        $advertisement = new Advertisement(new AdvertisementIdentifier(StrTestHelper::generateUuid()), $data->account, $wiki, Fixture::creative(), Fixture::terms(), $status);
        $this->app()->make(AdvertisementRepositoryInterface::class)->save($advertisement);

        return $advertisement;
    }
}
