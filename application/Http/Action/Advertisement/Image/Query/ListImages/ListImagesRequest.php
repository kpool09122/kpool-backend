<?php

declare(strict_types=1);

namespace Application\Http\Action\Advertisement\Image\Query\ListImages;

use Illuminate\Foundation\Http\FormRequest;

class ListImagesRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return ['page' => ['nullable', 'integer', 'min:1'], 'perPage' => ['nullable', 'integer', 'min:1', 'max:100']];
    }

    public function pageNumber(): int
    {
        return $this->integer('page', 1) ?: 1;
    }

    public function perPage(): int
    {
        return $this->integer('perPage', 20) ?: 20;
    }
}
