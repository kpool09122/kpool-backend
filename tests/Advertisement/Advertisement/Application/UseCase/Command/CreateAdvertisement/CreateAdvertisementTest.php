<?php

declare(strict_types=1);

namespace Tests\Advertisement\Advertisement\Application\UseCase\Command\CreateAdvertisement;

use DateTimeImmutable;
use DateTimeZone;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Group;
use RuntimeException;
use Source\Advertisement\Advertisement\Application\Exception\WikiNotFoundException;
use Source\Advertisement\Advertisement\Application\UseCase\Command\CreateAdvertisement\CreateAdvertisementInput;
use Source\Advertisement\Advertisement\Application\UseCase\Command\CreateAdvertisement\CreateAdvertisementInterface;
use Source\Advertisement\Advertisement\Application\UseCase\Command\CreateAdvertisement\CreateAdvertisementOutput;
use Source\Advertisement\Advertisement\Application\UseCase\Query\ListAdvertisements\ListAdvertisementsInput;
use Source\Advertisement\Advertisement\Application\UseCase\Query\ListAdvertisements\ListAdvertisementsInterface;
use Source\Advertisement\Advertisement\Application\UseCase\Query\ListAdvertisements\ListAdvertisementsOutput;
use Source\Advertisement\Advertisement\Domain\Exception\AdvertisementInputViolation;
use Source\Advertisement\Advertisement\Domain\Exception\InvalidAdvertisementInputException;
use Source\Advertisement\Advertisement\Domain\Repository\AdvertisementRepositoryInterface;
use Source\Advertisement\Advertisement\Domain\ValueObject\AdvertisementStatus;
use Source\Advertisement\Advertisement\Domain\ValueObject\Creative;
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
use Source\Shared\Domain\ValueObject\IdentityIdentifier;
use Source\Shared\Domain\ValueObject\ImagePath;
use Source\Shared\Domain\ValueObject\WikiIdentifier;
use Tests\Advertisement\Support\AdvertisementFixture;
use Tests\Helper\AdvertisementImageTestData;
use Tests\Helper\CreateWiki;
use Tests\Helper\StrTestHelper;
use Tests\TestCase;

#[Group('useDb')]
class CreateAdvertisementTest extends TestCase
{
    public function testMissingWikiAndMissingOrForeignImagesNeverCreateAdvertisements(): void
    {
        $data = AdvertisementImageTestData::create();
        $other = AdvertisementImageTestData::create();
        $wiki = new WikiIdentifier(StrTestHelper::generateUuid());
        $image = new Image(new ImageIdentifier(AdvertisementFixture::id()), $other->account, new ImagePath('foreign.webp'), $other->principal, new DateTimeImmutable());
        $repository = $this->app()->make(ImageRepositoryInterface::class);
        $defaultCreative = AdvertisementFixture::creative();
        $ownedImage = new Image(new ImageIdentifier(AdvertisementFixture::id(2)), $data->account, new ImagePath('owned.webp'), $data->principal, new DateTimeImmutable());
        $repository->save($ownedImage);
        $creatives = [
            new Creative($image->imageIdentifier(), $defaultCreative->destinationUrl(), $ownedImage->imageIdentifier()),
            new Creative($ownedImage->imageIdentifier(), $defaultCreative->destinationUrl(), $image->imageIdentifier()),
        ];
        $useCase = $this->app()->make(CreateAdvertisementInterface::class);
        $output = new CreateAdvertisementOutput();
        foreach ([false, true] as $saved) {
            if ($saved) {
                $repository->save($image);
            }

            foreach ($creatives as $creative) {
                $input = new CreateAdvertisementInput($data->account, $data->principal, $wiki, $creative, AdvertisementFixture::terms());

                try {
                    $useCase->process($input, $output);
                    self::fail('Missing and foreign images must be rejected.');
                } catch (ImageNotFoundException) {
                    self::assertNull($output->advertisement());
                    $this->assertDatabaseCount('advertisements', 0);
                }
            }
        }
        $ownImage = new Image($image->imageIdentifier(), $data->account, $image->imagePath(), $data->principal, $image->uploadedAt());
        $repository->save($ownImage);
        $input = new CreateAdvertisementInput($data->account, $data->principal, $wiki, $creatives[0], AdvertisementFixture::terms());

        try {
            $useCase->process($input, $output);
            self::fail('Missing Wiki must be rejected.');
        } catch (WikiNotFoundException) {
            self::assertNull($output->advertisement());
            $this->assertDatabaseCount('advertisements', 0);
        }
    }

    public function testFreshAuthorizationRejectsInactiveMissingForeignUnprivilegedAndDenySubjects(): void
    {
        $data = AdvertisementImageTestData::create();
        $other = AdvertisementImageTestData::create();
        $useCase = $this->app()->make(CreateAdvertisementInterface::class);
        $wiki = new WikiIdentifier(StrTestHelper::generateUuid());
        $output = new CreateAdvertisementOutput();
        $cases = [
            ['advertisement_principals', 'id', (string) $data->principal, 'status', 'suspended'],
            ['advertisement_principals', 'id', (string) $data->principal, 'status', 'forced_stop'],
            ['account_principals', 'account_id', (string) $data->account, 'status', 'suspended'],
            ['account_principals', 'account_id', (string) $data->account, 'status', 'forced_stop'],
            ['accounts', 'id', (string) $data->account, 'status', 'suspended'],
            ['accounts', 'id', (string) $data->account, 'status', 'forced_stop'],
            ['accounts', 'id', (string) $data->account, 'type', 'individual'],
        ];
        foreach ($cases as [$table, $key, $id, $field, $value]) {
            DB::table($table)->where($key, $id)->update([$field => $value]);

            try {
                $useCase->process(new CreateAdvertisementInput($data->account, $data->principal, $wiki, AdvertisementFixture::creative(), AdvertisementFixture::terms()), $output);
                self::fail('Inactive subjects must be rejected before resource lookup.');
            } catch (UnauthorizedException) {
                self::assertNull($output->advertisement());
            }
            DB::table($table)->where($key, $id)->update([$field => $field === 'type' ? 'corporation' : 'active']);
        }
        foreach ([new PrincipalIdentifier(StrTestHelper::generateUuid()), $other->principal, AdvertisementImageTestData::create(Role::OWNER, $data->account)->principal, AdvertisementImageTestData::create(Role::GENERAL, $data->account)->principal] as $principal) {
            try {
                $useCase->process(new CreateAdvertisementInput($data->account, $principal, $wiki, AdvertisementFixture::creative(), AdvertisementFixture::terms()), $output);
                self::fail('Fresh explicit create permission is required.');
            } catch (UnauthorizedException) {
                self::assertNull($output->advertisement());
            }
        }
        $policy = DB::table('advertisement_policies')->where('name', 'ADVERTISEMENT_CREATE')->sole();
        $statements = [['effect' => 'allow', 'actions' => ['advertisement_create'], 'resource_types' => ['advertisement'], 'condition' => null]];
        $statements[] = ['effect' => 'deny', 'actions' => ['advertisement_create'], 'resource_types' => ['advertisement'], 'condition' => null];
        DB::table('advertisement_policies')->where('id', $policy->id)->update(['statements' => json_encode($statements, JSON_THROW_ON_ERROR)]);

        try {
            $useCase->process(new CreateAdvertisementInput($data->account, $data->principal, $wiki, AdvertisementFixture::creative(), AdvertisementFixture::terms()), $output);
            self::fail('Deny overrides Allow.');
        } catch (UnauthorizedException) {
            $this->assertDatabaseCount('advertisements', 0);
        }
    }

    public function testRemovedDirectMembershipRejectsCreation(): void
    {
        $data = AdvertisementImageTestData::create();
        DB::table('account_principal_group_memberships')->delete();
        $this->expectException(UnauthorizedException::class);
        $this->app()->make(CreateAdvertisementInterface::class)->process(new CreateAdvertisementInput($data->account, $data->principal, new WikiIdentifier(StrTestHelper::generateUuid()), AdvertisementFixture::creative(), AdvertisementFixture::terms()), new CreateAdvertisementOutput());
    }

    public function testPrincipalSnapshotExposesCreateOnlyForAdministrator(): void
    {
        foreach ([Role::ADMINISTRATOR, Role::OWNER, Role::GENERAL] as $role) {
            $data = AdvertisementImageTestData::create($role);
            $identity = new IdentityIdentifier(TypedValue::string(DB::table('advertisement_principals')->where('id', (string) $data->principal)->soleValue('identity_id')));
            $snapshot = $this->app()->make(GetCurrentPrincipalInterface::class)->process(new GetCurrentPrincipalInput($identity, $data->account))->toArray();
            $actions = [];
            foreach ($snapshot['policies'] as $policy) {
                foreach ($policy['statements'] as $statement) {
                    array_push($actions, ...$statement['actions']);
                    if (in_array('advertisement_create', $statement['actions'], true)) {
                        self::assertContains('advertisement', $statement['resourceTypes']);
                    }
                }
            }
            self::assertSame($role === Role::ADMINISTRATOR, in_array('advertisement_create', $actions, true));
        }
    }

    public function testRejectsCreationWithPastStart(): void
    {
        $data = AdvertisementImageTestData::create();
        $wiki = new WikiIdentifier(StrTestHelper::generateUuid());
        CreateWiki::create((string) $wiki, 'talent', ['slug' => 'past-ad-' . $wiki]);
        $image = new Image(new ImageIdentifier(AdvertisementFixture::id()), $data->account, new ImagePath('ad.webp'), $data->principal, new DateTimeImmutable());
        $this->app()->make(ImageRepositoryInterface::class)->save($image);
        $terms = AdvertisementFixture::terms(startsAt: new DateTimeImmutable('yesterday', new DateTimeZone('UTC')));
        $input = new CreateAdvertisementInput($data->account, $data->principal, $wiki, AdvertisementFixture::creative(), $terms);
        $output = new CreateAdvertisementOutput();

        try {
            $this->app()->make(CreateAdvertisementInterface::class)->process($input, $output);
            self::fail('A new advertisement must not start in the past.');
        } catch (InvalidAdvertisementInputException $e) {
            self::assertSame(AdvertisementInputViolation::START_IN_PAST, $e->violation);
            self::assertNull($output->advertisement());
            $this->assertDatabaseCount('advertisements', 0);
        }
    }

    public function testLateFailureRollsBackRealCreation(): void
    {
        $data = AdvertisementImageTestData::create();
        $wiki = new WikiIdentifier(StrTestHelper::generateUuid());
        CreateWiki::create((string) $wiki, 'talent', ['slug' => 'rollback-' . $wiki]);
        $image = new Image(new ImageIdentifier(AdvertisementFixture::id()), $data->account, new ImagePath('ad.webp'), $data->principal, new DateTimeImmutable());
        $this->app()->make(ImageRepositoryInterface::class)->save($image);
        $failure = new RuntimeException('after save');

        try {
            DB::transaction(function () use ($data, $wiki, $failure): void {
                $terms = AdvertisementFixture::terms(startsAt: new DateTimeImmutable('tomorrow', new DateTimeZone('UTC')));
                $this->app()->make(CreateAdvertisementInterface::class)->process(new CreateAdvertisementInput($data->account, $data->principal, $wiki, AdvertisementFixture::creative(), $terms), new CreateAdvertisementOutput());
                $this->assertDatabaseCount('advertisements', 1);

                throw $failure;
            });
        } catch (RuntimeException $exception) {
            self::assertSame($failure, $exception);
        }
        $this->assertDatabaseCount('advertisements', 0);
        $this->assertDatabaseCount('advertisement_requests', 0);
    }

    public function testCreatesOnlyUnpublishedAdvertisementAndRoundTripsEveryValue(): void
    {
        $data = AdvertisementImageTestData::create();
        $wiki = new WikiIdentifier(StrTestHelper::generateUuid());
        CreateWiki::create((string) $wiki, 'talent', ['slug' => 'ad-' . $wiki]);
        $image = new Image(new ImageIdentifier(AdvertisementFixture::id()), $data->account, new ImagePath('images/ad.webp'), $data->principal, new DateTimeImmutable());
        $mobileImage = new Image(new ImageIdentifier(AdvertisementFixture::id(2)), $data->account, new ImagePath('images/ad-mobile.webp'), $data->principal, new DateTimeImmutable());
        $imageRepository = $this->app()->make(ImageRepositoryInterface::class);
        $imageRepository->save($image);
        $imageRepository->save($mobileImage);
        $creative = new Creative($image->imageIdentifier(), AdvertisementFixture::creative()->destinationUrl(), $mobileImage->imageIdentifier());
        $terms = AdvertisementFixture::terms(startsAt: new DateTimeImmutable('tomorrow', new DateTimeZone('UTC')));
        $input = new CreateAdvertisementInput($data->account, $data->principal, $wiki, $creative, $terms);
        $output = new CreateAdvertisementOutput();

        DB::transaction(fn () => $this->app()->make(CreateAdvertisementInterface::class)->process($input, $output));

        $advertisement = $output->advertisement();
        self::assertNotNull($advertisement);
        self::assertSame($input->accountIdentifier(), $advertisement->accountIdentifier());
        self::assertSame($wiki, $advertisement->wikiIdentifier());
        self::assertSame($input->creative(), $advertisement->creative());
        self::assertSame($input->terms(), $advertisement->terms());
        self::assertSame(AdvertisementStatus::UNPUBLISHED, $advertisement->status());
        $listOutput = new ListAdvertisementsOutput();
        $this->app()->make(ListAdvertisementsInterface::class)->process(new ListAdvertisementsInput($data->account, $data->principal), $listOutput);
        $listed = $listOutput->toArray();
        self::assertSame([(string) $advertisement->advertisementIdentifier()], array_column($listed['advertisements'], 'advertisementIdentifier'));
        self::assertSame('unpublished', $listed['advertisements'][0]['status']);
        self::assertSame((string) $image->imageIdentifier(), $listed['advertisements'][0]['imageIdentifier']);
        self::assertSame((string) $mobileImage->imageIdentifier(), $listed['advertisements'][0]['mobileImageIdentifier']);
        self::assertSame(['advertisementIdentifier' => (string) $advertisement->advertisementIdentifier()], $output->toArray());
        self::assertEquals($advertisement, $this->app()->make(AdvertisementRepositoryInterface::class)->findById($advertisement->advertisementIdentifier()));
        $this->assertDatabaseCount('advertisements', 1);
        $this->assertDatabaseCount('advertisement_requests', 0);
    }
}
