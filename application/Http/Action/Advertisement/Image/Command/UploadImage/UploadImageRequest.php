<?php

declare(strict_types=1);

namespace Application\Http\Action\Advertisement\Image\Command\UploadImage;

use Application\Http\Action\Support\RequestValue;
use Illuminate\Foundation\Http\FormRequest;

class UploadImageRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return ['base64EncodedImage' => ['required', 'string', 'max:13981016']];
    }

    public function base64EncodedImage(): string
    {
        return RequestValue::string($this->input('base64EncodedImage'));
    }
}
