<?php

declare(strict_types=1);

namespace Application\Models\Analyze\Wiki;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;

/**
 * @property string $id
 * @property string $day
 * @property string $dataset
 * @property bool $measured
 * @property CarbonImmutable|null $collected_at
 * @property string|null $classification_version
 * @property string|null $schema_version
 */
class WikiDailyCollection extends Model
{
    protected $table = 'analyze_wiki_daily_collections';
    protected $keyType = 'string';
    protected $guarded = [];
    public $incrementing = false;
    public $timestamps = false;

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['measured' => 'boolean', 'collected_at' => 'immutable_datetime'];
    }
}
