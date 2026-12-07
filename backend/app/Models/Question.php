<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\Eloquent\Relations\MorphMany;

class Question extends Model
{
    use SoftDeletes;

    public const TYPES = [
        'multiple_choice',
        'multiple_select',
        'true_false',
        'short_answer',
        'essay',
    ];

    public const DIFFICULTIES = [
        'easy',
        'medium',
        'hard',
    ];

    public const STATUSES = [
        'draft',
        'published',
        'archived',
    ];

    protected $fillable = [
        'topic_id',
        'type',
        'content',
        'explanation',
        'difficulty',
        'points',
        'status',
        'created_by',
    ];

    protected function casts(): array
    {
        return [
            'points' => 'decimal:2',
        ];
    }

    public function topic(): BelongsTo
    {
        return $this->belongsTo(Topic::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function options(): HasMany
    {
        return $this->hasMany(QuestionOption::class);
    }

    public function answers(): HasMany
    {
        return $this->hasMany(QuestionAnswer::class);
    }

    public function hints(): HasMany
    {
        return $this->hasMany(QuestionHint::class);
    }

    public function rubrics(): HasMany
    {
        return $this->hasMany(QuestionRubric::class);
    }
    
    public function mediaAttachments(): MorphMany
    {
        return $this->morphMany(MediaAttachment::class, 'attachable');
    }
}