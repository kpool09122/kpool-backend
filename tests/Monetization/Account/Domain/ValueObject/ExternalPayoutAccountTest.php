<?php

declare(strict_types=1);

namespace Tests\Monetization\Account\Domain\ValueObject;

use PHPUnit\Framework\TestCase;
use Source\Monetization\Account\Domain\ValueObject\ExternalAccountId;
use Source\Monetization\Account\Domain\ValueObject\ExternalPayoutAccount;
use Source\Monetization\Account\Domain\ValueObject\PayoutAccountMeta;

class ExternalPayoutAccountTest extends TestCase
{
    public function testPreservesMaskedMetadataAndProviderDefault(): void
    {
        $id = new ExternalAccountId('ba_test123');
        $meta = new PayoutAccountMeta('Bank', '6789', 'US', 'usd');
        $snapshot = new ExternalPayoutAccount($id, $meta, false);
        self::assertSame($id, $snapshot->externalAccountId);
        self::assertSame($meta, $snapshot->meta);
        self::assertFalse($snapshot->isDefault);
    }
}
