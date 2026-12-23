<?php

declare(strict_types=1);

namespace Application\Models\Wiki;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Carbon;
use Override;

/**
 * @property string $id
 * @property string $translation_set_identifier
 * @property string $slug
 * @property-read list<string> $available_languages
 * @property string $language
 * @property string $resource_type
 * @property ?string $image_identifier
 * @property array<array<string, mixed>> $sections
 * @property ?string $theme_color
 * @property ?string $font_style
 * @property ?string $title
 * @property ?string $meta_description
 * @property list<string>|null $keywords
 * @property int $version
 * @property ?string $owner_account_id
 * @property ?string $editor_id
 * @property ?string $approver_id
 * @property ?string $merger_id
 * @property ?string $source_editor_id
 * @property ?Carbon $merged_at
 * @property ?Carbon $translated_at
 * @property ?Carbon $approved_at
 * @property ?Carbon $published_at
 * @property-read ?WikiTalentBasic $talentBasic
 * @property-read ?WikiGroupBasic $groupBasic
 * @property-read ?WikiAgencyBasic $agencyBasic
 * @property-read ?WikiSongBasic $songBasic
 */
#[Fillable([
    'id',
    'translation_set_identifier',
    'slug',
    'language',
    'resource_type',
    'image_identifier',
    'sections',
    'theme_color',
    'font_style',
    'title',
    'meta_description',
    'keywords',
    'version',
    'owner_account_id',
    'editor_id',
    'approver_id',
    'merger_id',
    'source_editor_id',
    'merged_at',
    'translated_at',
    'approved_at',
    'published_at',
])]
#[Table(name: 'wikis', keyType: 'string')]
class Wiki extends Model
{
    #[Override]
    public $incrementing = false;

    #[Override]
    protected $casts = [
        'available_languages' => 'array',
        'sections' => 'array',
        'keywords' => 'array',
        'version' => 'integer',
        'merged_at' => 'datetime',
        'approved_at' => 'datetime',
        'translated_at' => 'datetime',
        'published_at' => 'datetime',
    ];

    /** @param Builder<self> $query */
    #[Scope]
    protected function withAvailableLanguages(Builder $query): void
    {
        // Public translations live in wikis, including legacy rows without a
        // publication timestamp. Aggregate them in the detail SELECT itself.
        $query->addSelect([
            'available_languages' => self::query()
                ->from('wikis as translations')
                ->selectRaw('json_agg(DISTINCT translations.language ORDER BY translations.language)')
                ->whereColumn('translations.translation_set_identifier', 'wikis.translation_set_identifier')
                ->whereColumn('translations.resource_type', 'wikis.resource_type'),
        ]);
    }

    public function displayName(): ?string
    {
        $name = match ($this->resource_type) {
            'talent' => $this->talentBasic?->name,
            'group' => $this->groupBasic?->name,
            'agency' => $this->agencyBasic?->name,
            'song' => $this->songBasic?->name,
            default => null,
        };

        return trim($name ?? '') !== '' ? $name : $this->title;
    }

    /**
     * @return HasOne<WikiTalentBasic>
     */
    public function talentBasic(): HasOne
    {
        return $this->hasOne(WikiTalentBasic::class, 'wiki_id', 'id');
    }

    /**
     * @return HasOne<WikiGroupBasic>
     */
    public function groupBasic(): HasOne
    {
        return $this->hasOne(WikiGroupBasic::class, 'wiki_id', 'id');
    }

    /**
     * @return HasOne<WikiAgencyBasic>
     */
    public function agencyBasic(): HasOne
    {
        return $this->hasOne(WikiAgencyBasic::class, 'wiki_id', 'id');
    }

    /**
     * @return HasOne<WikiSongBasic>
     */
    public function songBasic(): HasOne
    {
        return $this->hasOne(WikiSongBasic::class, 'wiki_id', 'id');
    }
}
