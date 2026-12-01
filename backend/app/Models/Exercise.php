<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Exercise extends Model
{
    use SoftDeletes;

    public const MODES = [
        'practice',
        'assignment',
    ];

    public const PURPOSES = [
        'practice',
        'assessment',
    ];

    public const STATUSES = [
        'draft',
        'published',
        'archived',
        'cancelled',
    ];

    protected $fillable = [
        'created_by',
        'mode',
        'purpose',
        'title',
        'status',
        'total_points',
        'shuffle_questions',
        'shuffle_options',
        'show_results',
        'show_correct_answers',
        'show_explanations',
        'selection_config',
    ];

    protected function casts(): array
    {
        return [
            'total_points' => 'decimal:2',
            'shuffle_questions' => 'boolean',
            'shuffle_options' => 'boolean',
            'show_results' => 'boolean',
            'show_correct_answers' => 'boolean',
            'show_explanations' => 'boolean',
            'selection_config' => 'array',
        ];
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function questions(): HasMany
    {
        return $this->hasMany(ExerciseQuestion::class)
            ->orderBy('position');
    }

    public function assignments(): HasMany
    {
        return $this->hasMany(ExerciseAssignment::class);
    }
}
