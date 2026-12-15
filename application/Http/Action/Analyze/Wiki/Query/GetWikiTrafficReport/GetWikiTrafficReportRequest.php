<?php

declare(strict_types=1);

namespace Application\Http\Action\Analyze\Wiki\Query\GetWikiTrafficReport;

use Illuminate\Foundation\Http\FormRequest;

class GetWikiTrafficReportRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'from' => ['required', 'date_format:Y-m-d'],
            'to' => ['required', 'date_format:Y-m-d'],
            'wikiIdentifier' => ['required', 'uuid'],
        ];
    }

    public function from(): string
    {
        return (string) $this->query('from');
    }

    public function to(): string
    {
        return (string) $this->query('to');
    }

    public function wikiIdentifier(): string
    {
        return (string) $this->query('wikiIdentifier');
    }
}
