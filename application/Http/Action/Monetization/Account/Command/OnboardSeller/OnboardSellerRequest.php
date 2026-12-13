<?php

declare(strict_types=1);

namespace Application\Http\Action\Monetization\Account\Command\OnboardSeller;

use Application\Http\Action\Concerns\ResolvesLanguage;
use Application\Http\Action\Support\RequestValue;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Source\Shared\Domain\ValueObject\CountryCode;

class OnboardSellerRequest extends FormRequest
{
    use ResolvesLanguage;

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'email' => ['missing'],
            'countryCode' => ['required', 'string', Rule::enum(CountryCode::class)],
            'monetizationAccountId' => ['prohibited'],
            'accountIdentifier' => ['prohibited'],
            'refreshUrl' => ['prohibited'],
            'returnUrl' => ['prohibited'],
        ];
    }

    public function countryCode(): string
    {
        return RequestValue::string($this->input('countryCode'));
    }
}
