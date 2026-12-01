<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class MediaAttachment extends Model
{
    use SoftDeletes;

    protected $fillable = [
        'media_id',
        'attachable_type',
        'attachable_id',
        'collection',
        'position',
    ];

    protected function casts(): array
    {
        return [
            'media_id' => 'integer',
            'attachable_id' => 'integer',
            'position' => 'integer',
        ];
    }

    public function media(): BelongsTo
    {
        return $this->belongsTo(Media::class);
    }

    public function attachable(): MorphTo
    {
        return $this->morphTo();
    }
}
