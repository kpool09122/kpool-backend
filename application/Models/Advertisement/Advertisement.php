<?php

declare(strict_types=1);

namespace Application\Models\Advertisement;

use Application\Models\Wiki\Wiki;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Override;

/**
 * @property string $id
 * @property string $account_id
 * @property string $wiki_id
 * @property-read ?Wiki $wiki
 * @property string $image_id
 * @property ?string $mobile_image_id
 * @property string $destination_url
 * @property int $cpc
 * @property int $budget
 * @property Carbon $starts_at
 * @property Carbon $ends_at
 * @property bool $auto_renew
 * @property string $status
 */
#[Fillable(['id', 'account_id', 'wiki_id', 'image_id', 'mobile_image_id', 'destination_url', 'cpc', 'budget', 'starts_at', 'ends_at', 'auto_renew', 'status'])]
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

    /** @return BelongsTo<Wiki, $this> */
    public function wiki(): BelongsTo
    {
        return $this->belongsTo(Wiki::class, 'wiki_id');
    }

    /** @param Builder<self> $query */
    #[Scope]
    protected function withTargetWiki(Builder $query): void
    {
        $query->with([
            'wiki:id,resource_type,title',
            'wiki.talentBasic:wiki_id,name',
            'wiki.groupBasic:wiki_id,name',
            'wiki.agencyBasic:wiki_id,name',
            'wiki.songBasic:wiki_id,name',
        ]);
    }
}
