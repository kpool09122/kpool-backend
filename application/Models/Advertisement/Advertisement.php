<?php

declare(strict_types=1);

namespace Application\Models\Advertisement;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Override;

/**
 * @property string $id
 * @property string $account_id
 * @property string $wiki_id
 * @property string $image_id
 * @property string $destination_url
 * @property int $cpc
 * @property int $budget
 * @property Carbon $starts_at
 * @property Carbon $ends_at
 * @property bool $auto_renew
 * @property string $status
 */
#[Fillable(['id', 'account_id', 'wiki_id', 'image_id', 'destination_url', 'cpc', 'budget', 'starts_at', 'ends_at', 'auto_renew', 'status'])]
#[Table(name: 'advertisements', keyType: 'string')]
class Advertisement extends Model
{
    #[Override]
    public $incrementing = false;

    #[Override]
    public $timestamps = false;

    #[Override]
    protected $casts = [
        'cpc' => 'integer',
        'budget' => 'integer',
        'starts_at' => 'datetime',
        'ends_at' => 'datetime',
        'auto_renew' => 'boolean',
    ];
}
