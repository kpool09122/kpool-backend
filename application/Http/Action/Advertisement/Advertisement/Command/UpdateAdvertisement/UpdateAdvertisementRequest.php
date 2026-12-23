<?php

declare(strict_types=1);

namespace Application\Http\Action\Advertisement\Advertisement\Command\UpdateAdvertisement;

use Application\Http\Action\Support\RequestValue;
use Illuminate\Foundation\Http\FormRequest;

class UpdateAdvertisementRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'advertisementIdentifier' => ['prohibited'],
            'accountIdentifier' => ['prohibited'],
            'wikiIdentifier' => ['prohibited'],
            'imageIdentifier' => ['required', 'uuid'],
            'mobileImageIdentifier' => ['required', 'uuid'],
            'destinationUrl' => ['required', 'string', 'url:http,https'],
            'cpc' => ['required', 'integer', 'min:20', 'max:9223372036854775807'],
            'budget' => ['required', 'integer', 'gte:cpc', 'max:9223372036854775807'],
            'startsAt' => ['required', 'date_format:Y-m-d\TH:i:sP,Y-m-d\TH:i:s\Z'],
            'endsAt' => ['required', 'date_format:Y-m-d\TH:i:sP,Y-m-d\TH:i:s\Z', 'after:startsAt'],
            'autoRenew' => ['required', 'boolean'],
        ];
    }

    public function advertisementIdentifier(): string
    {
        return RequestValue::string($this->route('advertisementIdentifier'));
    }

    public function imageIdentifier(): string
    {
        return RequestValue::string($this->input('imageIdentifier'));
    }

    public function mobileImageIdentifier(): string
    {
        return RequestValue::string($this->input('mobileImageIdentifier'));
    }

    public function destinationUrl(): string
    {
        return RequestValue::string($this->input('destinationUrl'));
    }

    public function startsAt(): string
    {
        return RequestValue::string($this->input('startsAt'));
    }

    public function endsAt(): string
    {
        return RequestValue::string($this->input('endsAt'));
    }

    public function cpc(): int
    {
        return RequestValue::integer($this->input('cpc'));
    }

    public function budget(): int
    {
        return RequestValue::integer($this->input('budget'));
    }

    public function autoRenew(): bool
    {
        return $this->boolean('autoRenew');
    }
}
