<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class ExerciseAssignment extends Model
{
    use SoftDeletes;

    public const STATUSES = [
        'assigned',
        'in_progress',
        'submitted',
        'graded',
        'cancelled',
    ];

    protected $fillable = [
        'exercise_id',
        'user_id',
        'status',
        'available_from',
        'due_at',
        'duration_minutes',
        'started_at',
        'submitted_at',
        'finished_at',
        'earned_points',
        'score',
    ];

    protected function casts(): array
    {
        return [
            'available_from' => 'datetime',
            'due_at' => 'datetime',
            'duration_minutes' => 'integer',
            'started_at' => 'datetime',
            'submitted_at' => 'datetime',
            'finished_at' => 'datetime',
            'earned_points' => 'decimal:2',
            'score' => 'decimal:2',
        ];
    }

    public function exercise(): BelongsTo
    {
        return $this->belongsTo(Exercise::class);
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function answers(): HasMany
    {
        return $this->hasMany(StudentAnswer::class);
    }
}
