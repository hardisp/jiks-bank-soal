<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class StudentAnswer extends Model
{
    use SoftDeletes;

    protected $fillable = [
        'exercise_assignment_id',
        'exercise_question_id',
        'answer',
        'is_correct',
        'earned_points',
        'feedback',
        'graded_by',
        'graded_at',
    ];

    protected function casts(): array
    {
        return [
            'answer' => 'array',
            'is_correct' => 'boolean',
            'earned_points' => 'decimal:2',
            'graded_at' => 'datetime',
        ];
    }

    public function assignment(): BelongsTo
    {
        return $this->belongsTo(ExerciseAssignment::class, 'exercise_assignment_id');
    }

    public function exerciseQuestion(): BelongsTo
    {
        return $this->belongsTo(ExerciseQuestion::class);
    }

    public function grader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'graded_by');
    }
}
