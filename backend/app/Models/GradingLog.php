<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class GradingLog extends Model
{
    public const UPDATED_AT = null;

    public const EVENT_INITIAL = 'initial';
    public const EVENT_CORRECTION = 'correction';

    public const EVENT_TYPES = [
        self::EVENT_INITIAL,
        self::EVENT_CORRECTION,
    ];

    protected $fillable = [
        'student_answer_id',
        'graded_by',
        'event_type',
        'previous_points',
        'new_points',
        'previous_is_correct',
        'new_is_correct',
        'previous_feedback',
        'new_feedback',
        'reason',
    ];

    protected function casts(): array
    {
        return [
            'previous_points' => 'decimal:2',
            'new_points' => 'decimal:2',
            'previous_is_correct' => 'boolean',
            'new_is_correct' => 'boolean',
            'created_at' => 'datetime',
        ];
    }

    public function studentAnswer(): BelongsTo
    {
        return $this->belongsTo(StudentAnswer::class);
    }

    public function grader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'graded_by');
    }
}
