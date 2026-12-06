<?php

declare(strict_types=1);

namespace Application\Http\Action\Monetization\Account\Command\PrepareCardRegistration;

use Application\Http\Action\Concerns\ResolvesLanguage;
use Application\Http\Action\Support\RequestValue;
use Illuminate\Foundation\Http\FormRequest;

class PrepareCardRegistrationRequest extends FormRequest
{
    use ResolvesLanguage;

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return ['paymentMethodIdentifier' => ['required', 'string', 'max:255', 'regex:/^pm_[A-Za-z0-9]{7,}$/D'], 'number' => ['prohibited'], 'cardNumber' => ['prohibited'], 'cvc' => ['prohibited']];
    }

    public function paymentMethodIdentifier(): string
    {
        return RequestValue::string($this->input('paymentMethodIdentifier'));
    }
}
