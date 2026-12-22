<?php

declare(strict_types=1);

namespace Application\Http\Action\Advertisement\Advertisement\Query\GetAdvertisement;

use Application\Http\Action\Concerns\ResolvesLanguage;
use Illuminate\Foundation\Http\FormRequest;

class GetAdvertisementRequest extends FormRequest
{
    use ResolvesLanguage;

    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return ['advertisementIdentifier' => ['required', 'uuid:7']];
    }

    /** @return array<string, mixed> */
    public function validationData(): array
    {
        return ['advertisementIdentifier' => $this->route('advertisementIdentifier')];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return ['advertisementIdentifier.uuid' => error_message('invalid_advertisement_identifier', $this->language())];
    }

    public function advertisementIdentifier(): string
    {
        return (string) $this->route('advertisementIdentifier');
    }
}
