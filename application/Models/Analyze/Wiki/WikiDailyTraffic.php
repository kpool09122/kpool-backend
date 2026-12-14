<?php

declare(strict_types=1);

namespace Application\Models\Analyze\Wiki;

use Illuminate\Database\Eloquent\Model;

/**
 * @property string $collection_id
 * @property string $wiki_identifier
 * @property int $total
 * @property list<array{category: string, counterpart: string, count: int}> $breakdown
 * @property list<string> $quality
 * @property string $status
 */
class WikiDailyTraffic extends Model
{
    protected $table = 'analyze_wiki_daily_traffic';
    protected $guarded = [];
    public $incrementing = false;
    public $timestamps = false;

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['total' => 'integer', 'breakdown' => 'array', 'quality' => 'array'];
    }
}
