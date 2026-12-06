<?php

declare(strict_types=1);

namespace Tests\Helper;

use Mockery;
use Source\Monetization\Principal\Domain\Entity\Principal;
use Source\Monetization\Principal\Domain\ValueObject\Action;
use Source\Monetization\Principal\Domain\ValueObject\PrincipalStatus;
use Source\Monetization\Principal\Domain\ValueObject\Resource;
use Source\Monetization\Principal\Domain\ValueObject\ResourceType;
use Source\Shared\Domain\ValueObject\AccountIdentifier;

class BankAccountLinkFixture extends PaymentCardFixture
{
    public function authorize(string $scenario = 'allowed', int $times = 1, ?bool $nextAllowed = null): void
    {
        $this->monetizationAccountRepository->shouldReceive('findByAccountIdentifier')->with($this->account->accountIdentifier())->times($times)->andReturn($scenario === 'missing account' ? null : $this->account);
        if ($scenario === 'missing account') {
            return;
        }
        $principal = new Principal($this->principalId, $this->identityId, $scenario === 'foreign principal' ? new AccountIdentifier(StrTestHelper::generateUuid()) : $this->account->accountIdentifier(), match ($scenario) {
            'suspended' => PrincipalStatus::SUSPENDED,
            'forced stop' => PrincipalStatus::FORCED_STOP,
            default => PrincipalStatus::ACTIVE,
        });
        $this->principalRepository->shouldReceive('findById')->with($this->principalId)->times($times)->andReturn($scenario === 'missing principal' ? null : $principal);
        if (in_array($scenario, ['missing principal', 'foreign principal', 'suspended', 'forced stop'], true)) {
            return;
        }
        $this->principalReachability->shouldReceive('canAccess')->with($this->identityId, $this->account->accountIdentifier())->times($times)->andReturn($scenario !== 'unreachable');
        if ($scenario === 'unreachable') {
            return;
        }
        $this->policyEvaluator->shouldReceive('evaluate')->with($principal, Action::BANK_ACCOUNT_MANAGE, Mockery::on(fn (Resource $resource): bool => $resource->type() === ResourceType::BANK_ACCOUNT && $resource->accountIdentifier() === $this->account->accountIdentifier()))->times($times)->andReturn(...($nextAllowed === null ? [$scenario !== 'denied'] : [true, $nextAllowed]));
    }
}
