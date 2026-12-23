<?php

declare(strict_types=1);

namespace Tests\Helper;

use DateTimeImmutable;
use Illuminate\Support\Facades\DB;
use Source\Advertisement\Advertisement\Domain\ValueObject\AdvertisementTerms;
use Source\Advertisement\Advertisement\Domain\ValueObject\ContractPeriod;
use Source\Advertisement\Advertisement\Domain\ValueObject\Creative;
use Source\Advertisement\Advertisement\Domain\ValueObject\DestinationUrl;
use Source\Advertisement\Image\Domain\Entity\Image;
use Source\Advertisement\Image\Domain\ValueObject\ImageIdentifier;
use Source\Advertisement\Principal\Domain\ValueObject\PrincipalIdentifier;
use Source\Shared\Domain\ValueObject\AccountIdentifier;
use Source\Shared\Domain\ValueObject\Currency;
use Source\Shared\Domain\ValueObject\IdentityIdentifier;
use Source\Shared\Domain\ValueObject\ImagePath;
use Source\Shared\Domain\ValueObject\Money;
use Source\Shared\Domain\ValueObject\WikiIdentifier;

readonly class AdvertisementPersistenceTestData
{
    public function __construct(public AccountIdentifier $account, public PrincipalIdentifier $principal, public WikiIdentifier $wiki)
    {
    }

    public static function create(): self
    {
        $account = new AccountIdentifier(StrTestHelper::generateUuid());
        $principal = new PrincipalIdentifier(StrTestHelper::generateUuid());
        $identity = new IdentityIdentifier(StrTestHelper::generateUuid());
        $wiki = new WikiIdentifier(StrTestHelper::generateUuid());
        CreateAccount::create((string) $account, ['type' => 'corporation']);
        CreateIdentity::create($identity, ['email' => (string) $identity . '@example.com']);
        DB::table('advertisement_principals')->insert([
            'id' => (string) $principal,
            'identity_id' => (string) $identity,
            'account_id' => (string) $account,
            'status' => 'active',
        ]);
        CreateWiki::create((string) $wiki, 'talent', ['slug' => 'tl-' . (string) $wiki]);

        return new self($account, $principal, $wiki);
    }

    public function image(?string $id = null, ?DateTimeImmutable $at = null): Image
    {
        return new Image(new ImageIdentifier($id ?? StrTestHelper::generateUuid()), $this->account, new ImagePath('/advertisements/example.webp'), $this->principal, $at ?? self::at());
    }

    public static function at(): DateTimeImmutable
    {
        return new DateTimeImmutable('2026-12-19T12:34:56+00:00');
    }

    public static function creative(Image $image, ?Image $mobileImage = null): Creative
    {
        return new Creative($image->imageIdentifier(), new DestinationUrl('https://example.com/advertisement?campaign=1'), ($mobileImage ?? $image)->imageIdentifier());
    }

    public static function terms(int $cpc = 25, int $budget = 10000, bool $renew = true): AdvertisementTerms
    {
        return new AdvertisementTerms(new Money($cpc, Currency::USD), new ContractPeriod(self::at(), self::at()->modify('+20 days')), new Money($budget, Currency::USD), $renew);
    }
}
