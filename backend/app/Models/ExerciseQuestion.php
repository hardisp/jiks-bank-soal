<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class ExerciseQuestion extends Model
{
    use SoftDeletes;

    protected $fillable = [
        'exercise_id',
        'question_id',
        'question_snapshot',
        'points',
        'position',
        'hints_enabled',
    ];

    protected function casts(): array
    {
        return [
            'question_snapshot' => 'array',
            'points' => 'decimal:2',
            'position' => 'integer',
            'hints_enabled' => 'boolean',
        ];
    }

    public function exercise(): BelongsTo
    {
        return $this->belongsTo(Exercise::class);
    }

    public function question(): BelongsTo
    {
        return $this->belongsTo(Question::class);
    }
}
