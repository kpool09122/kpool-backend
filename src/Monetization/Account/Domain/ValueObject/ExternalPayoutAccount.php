<?php

declare(strict_types=1);

namespace Source\Monetization\Account\Domain\ValueObject;

readonly class ExternalPayoutAccount
{
    public function __construct(
        public ExternalAccountId $externalAccountId,
        public PayoutAccountMeta $meta,
        public bool $isDefault,
    ) {
    }
}
