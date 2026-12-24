<?php

declare(strict_types=1);

namespace Application\Http\Action\Advertisement\Advertisement\Command\DeleteAdvertisement;

use Application\Http\Action\Support\RequestValue;
use Illuminate\Foundation\Http\FormRequest;

class DeleteAdvertisementRequest extends FormRequest
{
    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return [];
    }

    public function advertisementIdentifier(): string
    {
        return RequestValue::string($this->route('advertisementIdentifier'));
    }
}
