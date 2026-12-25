<?php

declare(strict_types=1);

namespace Application\Http\Action\Monetization\Prepaid\Command\StartPrepaidTopUp;

use Application\Http\Action\Concerns\ResolvesLanguage;
use Application\Http\Action\Support\RequestValue;
use Illuminate\Foundation\Http\FormRequest;

class StartPrepaidTopUpRequest extends FormRequest
{
    use ResolvesLanguage;

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'paymentMethodIdentifier' => ['required', 'uuid'],
            'amount' => ['required', 'integer:strict', 'min:1', 'max:99999999'],
            'idempotencyKey' => ['required', 'string', 'regex:/^[A-Za-z0-9_-]{1,128}$/D'],
            'accountIdentifier' => ['prohibited'],
            'customerId' => ['prohibited'],
            'paymentMethodId' => ['prohibited'],
            'clientSecret' => ['prohibited'],
        ];
    }

    public function paymentMethodIdentifier(): string
    {
        return RequestValue::string($this->input('paymentMethodIdentifier'));
    }

    public function amount(): int
    {
        return RequestValue::integer($this->input('amount'));
    }

    public function idempotencyKey(): string
    {
        return RequestValue::string($this->input('idempotencyKey'));
    }
}
