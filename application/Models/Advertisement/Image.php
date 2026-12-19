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
 * @property string $image_path
 * @property string $uploader_id
 * @property Carbon $uploaded_at
 */
#[Fillable(['id', 'account_id', 'image_path', 'uploader_id', 'uploaded_at'])]
#[Table(name: 'advertisement_images', keyType: 'string')]
class Image extends Model
{
    #[Override]
    public $incrementing = false;

    #[Override]
    public $timestamps = false;

    #[Override]
    protected $casts = ['uploaded_at' => 'datetime'];
}
