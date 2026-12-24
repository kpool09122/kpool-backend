<?php

declare(strict_types=1);

namespace Tests\Advertisement\Advertisement\Application\UseCase\Command\UpdateAdvertisement;

use DateTimeImmutable;
use DateTimeZone;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\TestWith;
use RuntimeException;
use Source\Advertisement\Advertisement\Application\Exception\AdvertisementNotFoundException;
use Source\Advertisement\Advertisement\Application\UseCase\Command\UpdateAdvertisement\UpdateAdvertisementInput;
use Source\Advertisement\Advertisement\Application\UseCase\Command\UpdateAdvertisement\UpdateAdvertisementInterface;
use Source\Advertisement\Advertisement\Application\UseCase\Command\UpdateAdvertisement\UpdateAdvertisementOutput;
use Source\Advertisement\Advertisement\Domain\Entity\Advertisement;
use Source\Advertisement\Advertisement\Domain\Exception\AdvertisementInputViolation;
use Source\Advertisement\Advertisement\Domain\Exception\AdvertisementUpdateUnavailableException;
use Source\Advertisement\Advertisement\Domain\Exception\InvalidAdvertisementInputException;
use Source\Advertisement\Advertisement\Domain\Repository\AdvertisementRepositoryInterface;
use Source\Advertisement\Advertisement\Domain\ValueObject\AdvertisementIdentifier;
use Source\Advertisement\Advertisement\Domain\ValueObject\AdvertisementStatus;
use Source\Advertisement\Advertisement\Domain\ValueObject\AdvertisementTerms;
use Source\Advertisement\Advertisement\Domain\ValueObject\ContractPeriod;
use Source\Advertisement\Advertisement\Domain\ValueObject\Creative;
use Source\Advertisement\Advertisement\Domain\ValueObject\DestinationUrl;
use Source\Advertisement\AdvertisementRequest\Domain\Entity\AdvertisementRequest;
use Source\Advertisement\AdvertisementRequest\Domain\Repository\AdvertisementRequestRepositoryInterface;
use Source\Advertisement\AdvertisementRequest\Domain\ValueObject\AdvertisementRequestIdentifier;
use Source\Advertisement\AdvertisementRequest\Domain\ValueObject\AdvertisementRequestStatus;
use Source\Advertisement\AdvertisementRequest\Domain\ValueObject\RejectionReason;
use Source\Advertisement\Image\Application\Exception\ImageNotFoundException;
use Source\Advertisement\Image\Domain\Entity\Image;
use Source\Advertisement\Image\Domain\Repository\ImageRepositoryInterface;
use Source\Advertisement\Image\Domain\ValueObject\ImageIdentifier;
use Source\Advertisement\Principal\Application\UseCase\Query\GetCurrentPrincipal\GetCurrentPrincipalInput;
use Source\Advertisement\Principal\Application\UseCase\Query\GetCurrentPrincipal\GetCurrentPrincipalInterface;
use Source\Advertisement\Principal\Domain\Entity\Role;
use Source\Advertisement\Principal\Domain\ValueObject\PrincipalIdentifier;
use Source\Advertisement\Shared\Domain\Exception\UnauthorizedException;
use Source\Shared\Domain\Support\TypedValue;
use Source\Shared\Domain\ValueObject\Currency;
use Source\Shared\Domain\ValueObject\IdentityIdentifier;
use Source\Shared\Domain\ValueObject\ImagePath;
use Source\Shared\Domain\ValueObject\Money;
use Source\Shared\Domain\ValueObject\WikiIdentifier;
use Tests\Advertisement\Support\AdvertisementFixture as Fixture;
use Tests\Helper\AdvertisementImageTestData;
use Tests\Helper\CreateWiki;
use Tests\Helper\StrTestHelper;
use Tests\TestCase;

#[Group('useDb')]
class UpdateAdvertisementTest extends TestCase
{
    public function testUpdatesSameAdvertisementWithoutReviewAndReturnsTheUpdatedEntity(): void
    {
        $data = AdvertisementImageTestData::create();
        $advertisement = $this->saveAdvertisement($data);
        $this->saveImage($data, 2);
        $this->saveImage($data, 3);
        $output = new UpdateAdvertisementOutput();
        $creative = new Creative(new ImageIdentifier(Fixture::id(2)), new DestinationUrl('https://example.com/2'), new ImageIdentifier(Fixture::id(3)));
        $startsAt = new DateTimeImmutable('tomorrow', new DateTimeZone('UTC'));
        $terms = new AdvertisementTerms(new Money(30, Currency::USD), new ContractPeriod($startsAt, $startsAt->modify('+19 days')), new Money(1234, Currency::USD), false);
        $input = new UpdateAdvertisementInput($data->account, $data->principal, $advertisement->advertisementIdentifier(), $creative, $terms);
        DB::flushQueryLog();
        DB::enableQueryLog();

        try {
            DB::transaction(fn () => $this->app()->make(UpdateAdvertisementInterface::class)->process($input, $output));
            $queries = DB::getQueryLog();
        } finally {
            DB::disableQueryLog();
        }
        $imageQueries = array_filter($queries, static fn (array $query): bool => str_contains($query['query'], '"advertisement_images"'));
        self::assertCount(1, $imageQueries);
        $stored = $this->app()->make(AdvertisementRepositoryInterface::class)->findById($advertisement->advertisementIdentifier());
        self::assertNotNull($stored);
        self::assertEquals($input->creative(), $stored->creative());
        self::assertEquals($input->terms(), $stored->terms());
        self::assertEquals($advertisement->wikiIdentifier(), $stored->wikiIdentifier());
        self::assertEquals($advertisement->accountIdentifier(), $stored->accountIdentifier());
        self::assertSame(AdvertisementStatus::UNPUBLISHED, $stored->status());
        self::assertEquals($stored, $output->advertisement());
        $this->assertDatabaseCount('advertisements', 1);
        $this->assertDatabaseCount('advertisement_requests', 0);
    }

    public function testPastStartCanBeRetainedButCannotBeChangedToAnotherPastStart(): void
    {
        $data = AdvertisementImageTestData::create();
        $startsAt = new DateTimeImmutable('yesterday', new DateTimeZone('UTC'));
        $advertisement = $this->saveAdvertisement($data, terms: Fixture::terms(startsAt: $startsAt));
        $identifier = $advertisement->advertisementIdentifier();
        $useCase = $this->app()->make(UpdateAdvertisementInterface::class);
        $output = new UpdateAdvertisementOutput();
        $unchangedStart = Fixture::terms(30, $startsAt);
        $useCase->process(new UpdateAdvertisementInput($data->account, $data->principal, $identifier, $advertisement->creative(), $unchangedStart), $output);
        self::assertSame(30, $output->toArray()['cpc']);

        $otherPastStart = Fixture::terms(40, $startsAt->modify('-1 day'));

        try {
            $useCase->process(new UpdateAdvertisementInput($data->account, $data->principal, $identifier, $advertisement->creative(), $otherPastStart), new UpdateAdvertisementOutput());
            self::fail('Changing the start to a past date must be rejected.');
        } catch (InvalidAdvertisementInputException $e) {
            self::assertSame(AdvertisementInputViolation::START_IN_PAST, $e->violation);
            $stored = $this->app()->make(AdvertisementRepositoryInterface::class)->findById($identifier);
            self::assertEquals($unchangedStart, $stored?->terms());
        }
    }

    public function testPendingReviewAndApprovedStatesRejectWithoutChangingPersistedValues(): void
    {
        $data = AdvertisementImageTestData::create();
        $useCase = $this->app()->make(UpdateAdvertisementInterface::class);
        foreach ([AdvertisementStatus::ACTIVE, AdvertisementStatus::STOPPED, AdvertisementStatus::UNPUBLISHED] as $status) {
            $advertisement = $this->saveAdvertisement($data, $status);
            if ($status === AdvertisementStatus::UNPUBLISHED) {
                $this->app()->make(AdvertisementRequestRepositoryInterface::class)->save(new AdvertisementRequest(new AdvertisementRequestIdentifier(StrTestHelper::generateUuid()), $data->account, $data->principal, $advertisement->wikiIdentifier(), $advertisement->creative(), $advertisement->terms(), new DateTimeImmutable(), $advertisement->advertisementIdentifier(), AdvertisementRequestStatus::PENDING, null, null, null));
            }
            $before = DB::table('advertisements')->where('id', (string) $advertisement->advertisementIdentifier())->first();

            try {
                $useCase->process(new UpdateAdvertisementInput($data->account, $data->principal, $advertisement->advertisementIdentifier(), Fixture::creative(2), Fixture::terms(30)), new UpdateAdvertisementOutput());
                self::fail('Pending review and approved states must conflict.');
            } catch (AdvertisementUpdateUnavailableException) {
                self::assertEquals($before, DB::table('advertisements')->where('id', (string) $advertisement->advertisementIdentifier())->first());
            }
        }
    }

    public function testMissingAndForeignAdvertisementsAreNotFound(): void
    {
        $data = AdvertisementImageTestData::create();
        $other = AdvertisementImageTestData::create();
        $foreign = $this->saveAdvertisement($other);
        foreach ([new AdvertisementIdentifier(StrTestHelper::generateUuid()), $foreign->advertisementIdentifier()] as $id) {
            try {
                $this->app()->make(UpdateAdvertisementInterface::class)->process(new UpdateAdvertisementInput($data->account, $data->principal, $id, Fixture::creative(2), Fixture::terms(30)), new UpdateAdvertisementOutput());
                self::fail('Foreign and missing advertisements must be hidden.');
            } catch (AdvertisementNotFoundException) {
                self::assertEquals($foreign, $this->app()->make(AdvertisementRepositoryInterface::class)->findById($foreign->advertisementIdentifier()));
            }
        }
    }

    public function testMissingAndForeignDesktopAndMobileImagesDoNotChangeTheAdvertisement(): void
    {
        $data = AdvertisementImageTestData::create();
        $advertisement = $this->saveAdvertisement($data);
        $other = AdvertisementImageTestData::create();
        foreach ([false, true] as $foreignSaved) {
            if ($foreignSaved) {
                $this->saveImage($other, 2);
            }
            foreach ([new Creative(new ImageIdentifier(Fixture::id(2)), Fixture::creative()->destinationUrl(), new ImageIdentifier(Fixture::id())), new Creative(new ImageIdentifier(Fixture::id()), Fixture::creative()->destinationUrl(), new ImageIdentifier(Fixture::id(2)))] as $creative) {
                try {
                    $this->app()->make(UpdateAdvertisementInterface::class)->process(new UpdateAdvertisementInput($data->account, $data->principal, $advertisement->advertisementIdentifier(), $creative, Fixture::terms(30)), new UpdateAdvertisementOutput());
                    self::fail('Each image must exist in the selected corporation.');
                } catch (ImageNotFoundException) {
                    self::assertEquals($advertisement, $this->app()->make(AdvertisementRepositoryInterface::class)->findById($advertisement->advertisementIdentifier()));
                }
            }
        }
    }

    public function testUpdatePermissionIsFreshAndIndependentOfReadCreateAndImageReadPermissions(): void
    {
        $data = AdvertisementImageTestData::create();
        $advertisement = $this->saveAdvertisement($data);
        $useCase = $this->app()->make(UpdateAdvertisementInterface::class);
        $input = new UpdateAdvertisementInput($data->account, $data->principal, $advertisement->advertisementIdentifier(), Fixture::creative(), Fixture::terms(30));
        DB::table('advertisement_policies')->whereIn('name', ['ADVERTISEMENT_READ', 'ADVERTISEMENT_CREATE', 'IMAGE_READ'])->update(['statements' => '[]']);
        $output = new UpdateAdvertisementOutput();
        $useCase->process($input, $output);
        self::assertSame(30, $output->toArray()['cpc']);
        foreach ([[], [
            ['effect' => 'allow', 'actions' => ['advertisement_update'], 'resource_types' => ['advertisement'], 'condition' => null],
            ['effect' => 'deny', 'actions' => ['advertisement_update'], 'resource_types' => ['advertisement'], 'condition' => null],
        ]] as $statements) {
            DB::table('advertisement_policies')->where('name', 'ADVERTISEMENT_UPDATE')->update(['statements' => json_encode($statements, JSON_THROW_ON_ERROR)]);

            try {
                $useCase->process($input, new UpdateAdvertisementOutput());
                self::fail('Missing Allow and explicit Deny must reject on the same singleton.');
            } catch (UnauthorizedException) {
                self::assertSame(30, $this->app()->make(AdvertisementRepositoryInterface::class)->findById($advertisement->advertisementIdentifier())?->terms()->cpc()->amount());
            }
        }
    }

    public function testInactiveAndForeignSubjectsAndRemovedMembershipCannotUpdate(): void
    {
        $data = AdvertisementImageTestData::create();
        $advertisement = $this->saveAdvertisement($data);
        $useCase = $this->app()->make(UpdateAdvertisementInterface::class);
        $input = new UpdateAdvertisementInput($data->account, $data->principal, $advertisement->advertisementIdentifier(), Fixture::creative(), Fixture::terms(30));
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
                $useCase->process($input, new UpdateAdvertisementOutput());
                self::fail('Inactive subjects must not update.');
            } catch (UnauthorizedException) {
                self::assertEquals($advertisement, $this->app()->make(AdvertisementRepositoryInterface::class)->findById($advertisement->advertisementIdentifier()));
            }
            DB::table($table)->where($key, $id)->update([$field => $field === 'type' ? 'corporation' : 'active']);
        }
        foreach ([new PrincipalIdentifier(StrTestHelper::generateUuid()), AdvertisementImageTestData::create()->principal, AdvertisementImageTestData::create(Role::OWNER, $data->account)->principal, AdvertisementImageTestData::create(Role::GENERAL, $data->account)->principal] as $principal) {
            try {
                $useCase->process(new UpdateAdvertisementInput($data->account, $principal, $advertisement->advertisementIdentifier(), Fixture::creative(), Fixture::terms(30)), new UpdateAdvertisementOutput());
                self::fail('The executing principal needs update permission in the selected account.');
            } catch (UnauthorizedException) {
                self::assertEquals($advertisement, $this->app()->make(AdvertisementRepositoryInterface::class)->findById($advertisement->advertisementIdentifier()));
            }
        }
        DB::table('account_principal_group_memberships')->delete();
        $this->expectException(UnauthorizedException::class);
        $useCase->process($input, new UpdateAdvertisementOutput());
    }

    public function testPrincipalSnapshotExposesUpdateOnlyForAdministrator(): void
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
            self::assertSame($role === Role::ADMINISTRATOR, in_array('advertisement_update', $actions, true));
        }
    }

    public function testFailureAfterRealWriteRollsBackTheUpdate(): void
    {
        $data = AdvertisementImageTestData::create();
        $advertisement = $this->saveAdvertisement($data);
        $failure = new RuntimeException('after update');

        try {
            DB::transaction(function () use ($data, $advertisement, $failure): void {
                $this->app()->make(UpdateAdvertisementInterface::class)->process(new UpdateAdvertisementInput($data->account, $data->principal, $advertisement->advertisementIdentifier(), Fixture::creative(), Fixture::terms(30)), new UpdateAdvertisementOutput());
                self::assertSame(30, $this->app()->make(AdvertisementRepositoryInterface::class)->findById($advertisement->advertisementIdentifier())?->terms()->cpc()->amount());

                throw $failure;
            });
        } catch (RuntimeException $e) {
            self::assertSame($failure, $e);
        }
        self::assertEquals($advertisement, $this->app()->make(AdvertisementRepositoryInterface::class)->findById($advertisement->advertisementIdentifier()));
        $this->assertDatabaseCount('advertisement_requests', 0);
    }

    #[TestWith(['javascript:alert(1)', 20, 100, '2026-01-01', '2026-02-01'])]
    #[TestWith(['https://user:password@example.com', 20, 100, '2026-01-01', '2026-02-01'])]
    #[TestWith(['https://example.com', 19, 100, '2026-01-01', '2026-02-01'])]
    #[TestWith(['https://example.com', 30, 29, '2026-01-01', '2026-02-01'])]
    #[TestWith(['https://example.com', 20, 100, '2026-01-01', '2026-01-01'])]
    #[TestWith(['https://example.com', 20, 100, '2026-01-01', '2026-02-02'])]
    public function testInvalidUpdatedConditionsLeaveExistingDataUnchanged(string $url, int $cpc, int $budget, string $start, string $end): void
    {
        $data = AdvertisementImageTestData::create();
        $advertisement = $this->saveAdvertisement($data);

        try {
            $creative = new Creative(new ImageIdentifier(Fixture::id()), new DestinationUrl($url), new ImageIdentifier(Fixture::id()));
            $terms = new AdvertisementTerms(new Money($cpc, Currency::USD), new ContractPeriod(new DateTimeImmutable($start), new DateTimeImmutable($end)), new Money($budget, Currency::USD), false);
            $this->app()->make(UpdateAdvertisementInterface::class)->process(new UpdateAdvertisementInput($data->account, $data->principal, $advertisement->advertisementIdentifier(), $creative, $terms), new UpdateAdvertisementOutput());
            self::fail('Invalid replacement values must be rejected.');
        } catch (InvalidArgumentException) {
            self::assertEquals($advertisement, $this->app()->make(AdvertisementRepositoryInterface::class)->findById($advertisement->advertisementIdentifier()));
        }
    }

    public function testRejectedHistoryAndAnotherAdvertisementsPendingRequestDoNotBlockUpdate(): void
    {
        $data = AdvertisementImageTestData::create();
        $advertisement = $this->saveAdvertisement($data);
        $otherAdvertisement = $this->saveAdvertisement($data);
        $repository = $this->app()->make(AdvertisementRequestRepositoryInterface::class);
        foreach ([$advertisement, $otherAdvertisement] as $target) {
            $request = new AdvertisementRequest(new AdvertisementRequestIdentifier(StrTestHelper::generateUuid()), $data->account, $data->principal, $target->wikiIdentifier(), $target->creative(), $target->terms(), new DateTimeImmutable('2026-01-01'), $target->advertisementIdentifier(), AdvertisementRequestStatus::PENDING, null, null, null);
            if ($target === $advertisement) {
                $request->reject($data->principal, new DateTimeImmutable('2026-01-02'), new RejectionReason('Rejected'));
            }
            $repository->save($request);
        }
        $output = new UpdateAdvertisementOutput();
        $this->app()->make(UpdateAdvertisementInterface::class)->process(new UpdateAdvertisementInput($data->account, $data->principal, $advertisement->advertisementIdentifier(), Fixture::creative(), Fixture::terms(30)), $output);
        self::assertSame(30, $output->toArray()['cpc']);
        $this->assertDatabaseCount('advertisement_requests', 2);
        self::assertEquals($otherAdvertisement, $this->app()->make(AdvertisementRepositoryInterface::class)->findById($otherAdvertisement->advertisementIdentifier()));
    }

    private function saveImage(AdvertisementImageTestData $data, int $number = 1): void
    {
        $this->app()->make(ImageRepositoryInterface::class)->save(new Image(new ImageIdentifier(Fixture::id($number)), $data->account, new ImagePath('images/ad-' . $number . '.webp'), $data->principal, new DateTimeImmutable()));
    }

    private function saveAdvertisement(AdvertisementImageTestData $data, AdvertisementStatus $status = AdvertisementStatus::UNPUBLISHED, ?AdvertisementTerms $terms = null): Advertisement
    {
        $wiki = new WikiIdentifier(StrTestHelper::generateUuid());
        CreateWiki::create((string) $wiki, 'talent', ['slug' => 'update-' . $wiki]);
        $this->saveImage($data);
        $advertisement = new Advertisement(new AdvertisementIdentifier(StrTestHelper::generateUuid()), $data->account, $wiki, Fixture::creative(), $terms ?? Fixture::terms(), $status);
        $this->app()->make(AdvertisementRepositoryInterface::class)->save($advertisement);

        return $advertisement;
    }
}
