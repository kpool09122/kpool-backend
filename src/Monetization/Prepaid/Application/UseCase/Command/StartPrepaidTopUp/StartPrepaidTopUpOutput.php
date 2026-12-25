<?php

declare(strict_types=1);

namespace Source\Monetization\Prepaid\Application\UseCase\Command\StartPrepaidTopUp;

use Source\Monetization\Prepaid\Application\Service\TopUpPaymentResult;
use Source\Monetization\Prepaid\Domain\Entity\PrepaidTopUp;
use Source\Monetization\Prepaid\Domain\ValueObject\TopUpPaymentStatus;

class StartPrepaidTopUpOutput implements StartPrepaidTopUpOutputPort
{
    private ?PrepaidTopUp $topUp = null;
    private ?TopUpPaymentResult $result = null;
    private bool $created = false;

    public function setTopUp(PrepaidTopUp $topUp, TopUpPaymentResult $result, bool $created): void
    {
        $this->topUp = $topUp;
        $this->result = $result;
        $this->created = $created;
    }

    public function created(): bool
    {
        return $this->created;
    }

    public function status(): ?TopUpPaymentStatus
    {
        return $this->result?->status;
    }

    /** @return array<string, int|string> */
    public function toArray(): array
    {
        if ($this->topUp === null || $this->result === null) {
            return [];
        }
        $data = [
            'topUpIdentifier' => (string) $this->topUp->topUpIdentifier(),
            'paymentIntentIdentifier' => (string) $this->result->paymentIntentId,
            'accountSnapshotIdentifier' => (string) $this->topUp->snapshotIdentifier(),
            'amount' => $this->topUp->money()->amount(),
            'currency' => 'USD',
            'status' => $this->result->status->value,
        ];
        if ($this->result->status === TopUpPaymentStatus::REQUIRES_ACTION && $this->result->clientSecret !== null) {
            $data['clientSecret'] = $this->result->clientSecret;
        }

        return $data;
    }
}
