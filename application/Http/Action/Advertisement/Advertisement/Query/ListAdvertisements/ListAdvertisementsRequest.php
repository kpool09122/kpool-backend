<?php

declare(strict_types=1);

namespace Application\Http\Action\Advertisement\Advertisement\Query\ListAdvertisements;

use Illuminate\Foundation\Http\FormRequest;

class ListAdvertisementsRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'cursor' => ['nullable', 'string', 'max:2048'],
            'perPage' => ['nullable', 'integer', 'min:1', 'max:100'],
        ];
    }

    public function cursor(): ?string
    {
        $cursor = $this->input('cursor');

        return is_string($cursor) ? $cursor : null;
    }

    public function perPage(): ?int
    {
        return $this->input('perPage') === null ? null : $this->integer('perPage');
    }
}
