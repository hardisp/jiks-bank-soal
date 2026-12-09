<?php

namespace App\Services\Question;

use App\Exceptions\BusinessRuleException;
use App\Models\Question;
use App\Models\Topic;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Arr;
use App\Models\ExerciseQuestion;
use App\Models\QuestionChangeLog;

class QuestionService
{
    private const TYPES = [
        'multiple_choice',
        'multiple_select',
        'true_false',
        'short_answer',
        'essay',
    ];

    private const DIFFICULTIES = ['easy', 'medium', 'hard'];

    private const STATUSES = ['draft', 'published', 'archived'];

    public function create(array $data, User $actor): Question
    {
        return DB::transaction(function () use ($data, $actor) {
            $topic = Topic::query()
                ->whereKey($data['topic_id'] ?? null)
                ->lockForUpdate()
                ->first();

            if (! $topic || ! $topic->is_active) {
                throw new BusinessRuleException(
                    'Question must belong to an active topic.'
                );
            }

            $type = $data['type'] ?? null;
            $difficulty = $data['difficulty'] ?? null;
            $status = $data['status'] ?? 'draft';
            $content = $data['content'] ?? null;
            $points = $data['points'] ?? 1;

            $this->ensureAllowedValue($type, self::TYPES, 'question type');
            $this->ensureAllowedValue(
                $difficulty,
                self::DIFFICULTIES,
                'question difficulty'
            );
            $this->ensureAllowedValue($status, self::STATUSES, 'question status');

            if (! is_string($content) || trim($content) === '') {
                throw new BusinessRuleException(
                    'Question content must not be empty.'
                );
            }

            if (! is_numeric($points) || (float) $points <= 0) {
                throw new BusinessRuleException(
                    'Question points must be greater than zero.'
                );
            }

            $collections = [
                'options' => $this->normalizeCollection($data, 'options'),
                'answers' => $this->normalizeCollection($data, 'answers'),
                'hints' => $this->normalizeCollection($data, 'hints'),
                'rubrics' => $this->normalizeCollection($data, 'rubrics'),
            ];

            $this->validateCollectionCompatibility($type, $collections);

            $collections['options'] = $this->normalizeOptions(
                $type,
                $collections['options']
            );
            $collections['answers'] = $this->normalizeAnswers(
                $collections['answers']
            );
            $collections['hints'] = $this->normalizeHints(
                $collections['hints']
            );
            $collections['rubrics'] = $this->normalizeRubrics(
                $collections['rubrics']
            );

            if ($status === 'published') {
                $this->validatePublishConfiguration($type, $collections);
            }

            $question = Question::query()->create([
                'topic_id' => $topic->id,
                'type' => $type,
                'content' => trim($content),
                'explanation' => $data['explanation'] ?? null,
                'difficulty' => $difficulty,
                'points' => $points,
                'status' => $status,
                'created_by' => $actor->id,
            ]);

            foreach ($collections['options'] as $option) {
                $question->options()->create($option);
            }

            foreach ($collections['answers'] as $answer) {
                $question->answers()->create($answer);
            }

            foreach ($collections['hints'] as $hint) {
                $question->hints()->create($hint);
            }

            foreach ($collections['rubrics'] as $rubric) {
                $question->rubrics()->create($rubric);
            }

            return $question->load([
                'options',
                'answers',
                'hints',
                'rubrics',
            ]);
        }, 3);
    }

    private function ensureAllowedValue(
        mixed $value,
        array $allowed,
        string $field
    ): void {
        if (! in_array($value, $allowed, true)) {
            throw new BusinessRuleException('Invalid ' . $field . '.');
        }
    }

    private function questionAuditValues(Question $question): array
    {
        $fields = [
            'topic_id',
            'type',
            'content',
            'explanation',
            'difficulty',
            'points',
            'status',
        ];

        return array_intersect_key(
            $question->getAttributes(),
            array_flip($fields)
        );
    }

    private function childAuditValues(string $collection, $item): array
    {
        $fields = match ($collection) {
            'options' => [
                'content',
                'is_correct',
                'position',
            ],
            'answers' => [
                'answer',
                'is_case_sensitive',
            ],
            'hints' => [
                'content',
                'is_active',
                'position',
            ],
            'rubrics' => [
                'description',
                'points',
                'position',
            ],
            default => throw new BusinessRuleException(
                'Unsupported question child collection.'
            ),
        };

        return array_intersect_key(
            $item->getAttributes(),
            array_flip($fields)
        );
    }

    private function recordQuestionChange(
        Question $question,
        User $actor,
        string $action,
        string $entityType,
        ?int $entityId,
        ?array $oldValues = null,
        ?array $newValues = null,
    ): void {
        QuestionChangeLog::query()->create([
            'question_id' => $question->id,
            'changed_by' => $actor->id,
            'action' => $action,
            'entity_type' => $entityType,
            'entity_id' => $entityId,
            'old_values' => $oldValues,
            'new_values' => $newValues,
        ]);
    }


    public function update(
        Question $question,
        array $data,
        User $actor
    ): Question {
        return DB::transaction(function () use ($question, $data, $actor) {
            $question = Question::query()
                ->whereKey($question->id)
                ->lockForUpdate()
                ->firstOrFail();

            $shouldAudit = ExerciseQuestion::withTrashed()
                ->where('question_id', $question->id)
                ->exists();

            $oldQuestionValues = $this->questionAuditValues($question);

            $allowedKeys = [
                'topic_id',
                'type',
                'content',
                'explanation',
                'difficulty',
                'points',
                'status',
                'options',
                'answers',
                'hints',
                'rubrics',
            ];

            $unknownKeys = array_diff(array_keys($data), $allowedKeys);

            if ($unknownKeys !== []) {
                throw new BusinessRuleException(
                    'Unsupported question fields: ' . implode(', ', $unknownKeys)
                );
            }

            $attributes = [
                'topic_id' => $question->topic_id,
                'type' => $question->type,
                'content' => $question->content,
                'explanation' => $question->explanation,
                'difficulty' => $question->difficulty,
                'points' => $question->points,
                'status' => $question->status,
            ];

            foreach (array_keys($attributes) as $key) {
                if (array_key_exists($key, $data)) {
                    $attributes[$key] = $data[$key];
                }
            }

            $topic = Topic::query()
                ->whereKey($attributes['topic_id'])
                ->lockForUpdate()
                ->first();

            if (! $topic || ! $topic->is_active) {
                throw new BusinessRuleException(
                    'Question must belong to an active topic.'
                );
            }

            $this->ensureAllowedValue(
                $attributes['type'],
                self::TYPES,
                'question type'
            );

            $this->ensureAllowedValue(
                $attributes['difficulty'],
                self::DIFFICULTIES,
                'question difficulty'
            );

            $this->ensureAllowedValue(
                $attributes['status'],
                self::STATUSES,
                'question status'
            );

            if (
                ! is_string($attributes['content'])
                || trim($attributes['content']) === ''
            ) {
                throw new BusinessRuleException(
                    'Question content must not be empty.'
                );
            }

            if (
                ! is_numeric($attributes['points'])
                || (float) $attributes['points'] <= 0
            ) {
                throw new BusinessRuleException(
                    'Question points must be greater than zero.'
                );
            }

            if (
                $attributes['explanation'] !== null
                && ! is_string($attributes['explanation'])
            ) {
                throw new BusinessRuleException(
                    'Question explanation must be a string or null.'
                );
            }

            $oldChildRecords = [
                'options' => $question->options()->get(),
                'answers' => $question->answers()->get(),
                'hints' => $question->hints()->get(),
                'rubrics' => $question->rubrics()->get(),
            ];

            $currentCollections = [
                'options' => $oldChildRecords['options']
                    ->map(fn($item) => [
                        'content' => $item->content,
                        'is_correct' => $item->is_correct,
                        'position' => $item->position,
                    ])->all(),

                'answers' => $oldChildRecords['answers']
                    ->map(fn($item) => [
                        'answer' => $item->answer,
                        'is_case_sensitive' => $item->is_case_sensitive,
                    ])->all(),

                'hints' => $oldChildRecords['hints']
                    ->map(fn($item) => [
                        'content' => $item->content,
                        'is_active' => $item->is_active,
                        'position' => $item->position,
                    ])->all(),

                'rubrics' => $oldChildRecords['rubrics']
                    ->map(fn($item) => [
                        'description' => $item->description,
                        'points' => $item->points,
                        'position' => $item->position,
                    ])->all(),
            ];

            // $currentCollections = [
            //     'options' => $question->options()
            //         ->get()
            //         ->map(fn($item) => [
            //             'content' => $item->content,
            //             'is_correct' => $item->is_correct,
            //             'position' => $item->position,
            //         ])->all(),

            //     'answers' => $question->answers()
            //         ->get()
            //         ->map(fn($item) => [
            //             'answer' => $item->answer,
            //             'is_case_sensitive' => $item->is_case_sensitive,
            //         ])->all(),

            //     'hints' => $question->hints()
            //         ->get()
            //         ->map(fn($item) => [
            //             'content' => $item->content,
            //             'is_active' => $item->is_active,
            //             'position' => $item->position,
            //         ])->all(),

            //     'rubrics' => $question->rubrics()
            //         ->get()
            //         ->map(fn($item) => [
            //             'description' => $item->description,
            //             'points' => $item->points,
            //             'position' => $item->position,
            //         ])->all(),
            // ];

            $collections = [];

            foreach ($currentCollections as $key => $currentItems) {
                $collections[$key] = array_key_exists($key, $data)
                    ? $this->normalizeCollection($data, $key)
                    : $currentItems;
            }

            $this->validateCollectionCompatibility(
                $attributes['type'],
                $collections
            );

            $collections['options'] = $this->normalizeOptions(
                $attributes['type'],
                $collections['options']
            );

            $collections['answers'] = $this->normalizeAnswers(
                $collections['answers']
            );

            $collections['hints'] = $this->normalizeHints(
                $collections['hints']
            );

            $collections['rubrics'] = $this->normalizeRubrics(
                $collections['rubrics']
            );

            if ($attributes['status'] === 'published') {
                $this->validatePublishConfiguration(
                    $attributes['type'],
                    $collections
                );
            }

            $question->update($attributes);

            $entityTypes = [
                'options' => 'question_option',
                'answers' => 'question_answer',
                'hints' => 'question_hint',
                'rubrics' => 'question_rubric',
            ];

            foreach (['options', 'answers', 'hints', 'rubrics'] as $key) {
                if (! array_key_exists($key, $data)) {
                    continue;
                }

                $relation = $question->{$key}();
                $entityType = $entityTypes[$key];

                foreach ($oldChildRecords[$key] as $oldItem) {
                    $oldValues = $this->childAuditValues($key, $oldItem);

                    $oldItem->delete();

                    if ($shouldAudit) {
                        $this->recordQuestionChange(
                            question: $question,
                            actor: $actor,
                            action: 'deleted',
                            entityType: $entityType,
                            entityId: $oldItem->id,
                            oldValues: $oldValues,
                        );
                    }
                }

                foreach ($collections[$key] as $item) {
                    $newItem = $relation->create($item);

                    if ($shouldAudit) {
                        $this->recordQuestionChange(
                            question: $question,
                            actor: $actor,
                            action: 'created',
                            entityType: $entityType,
                            entityId: $newItem->id,
                            newValues: $this->childAuditValues($key, $newItem),
                        );
                    }
                }
            }

            if ($shouldAudit) {
                $newQuestionValues = $this->questionAuditValues($question->refresh());

                if ($oldQuestionValues !== $newQuestionValues) {
                    $this->recordQuestionChange(
                        question: $question,
                        actor: $actor,
                        action: 'updated',
                        entityType: 'question',
                        entityId: $question->id,
                        oldValues: $oldQuestionValues,
                        newValues: $newQuestionValues,
                    );
                }
            }

            return $question->refresh()->load([
                'options',
                'answers',
                'hints',
                'rubrics',
            ]);
        }, 3);
    }


    private function normalizeCollection(array $data, string $key): array
    {
        $collection = $data[$key] ?? [];

        if (! is_array($collection)) {
            throw new BusinessRuleException(
                ucfirst($key) . ' must be an array.'
            );
        }

        return array_values($collection);
    }

    private function validateCollectionCompatibility(
        string $type,
        array $collections
    ): void {
        $allowed = match ($type) {
            'multiple_choice', 'multiple_select', 'true_false' => [
                'options',
                'hints',
            ],
            'short_answer' => ['answers', 'hints'],
            'essay' => ['hints', 'rubrics'],
        };

        foreach ($collections as $key => $items) {
            if ($items !== [] && ! in_array($key, $allowed, true)) {
                throw new BusinessRuleException(
                    ucfirst($key) . ' are not allowed for this question type.'
                );
            }
        }
    }

    private function normalizeOptions(string $type, array $options): array
    {
        $normalized = [];
        $positions = [];

        foreach ($options as $index => $option) {
            if (
                ! is_array($option)
                || ! isset($option['content'])
                || ! is_string($option['content'])
                || trim($option['content']) === ''
            ) {
                throw new BusinessRuleException(
                    'Each option must contain non-empty content.'
                );
            }

            $isCorrect = $option['is_correct'] ?? false;

            if (! is_bool($isCorrect)) {
                throw new BusinessRuleException(
                    'Option is_correct must be a boolean.'
                );
            }

            $position = $option['position'] ?? $index;
            $this->validatePosition($position, $positions, 'option');

            $normalized[] = [
                'content' => trim($option['content']),
                'is_correct' => $isCorrect,
                'position' => $position,
            ];
        }

        if ($type === 'true_false' && $normalized !== []) {
            $labels = array_map(
                fn(array $option) => mb_strtolower($option['content']),
                $normalized
            );

            if (
                count($normalized) !== 2
                || count(array_unique($labels)) !== 2
                || ! in_array('benar', $labels, true)
                || ! in_array('salah', $labels, true)
            ) {
                throw new BusinessRuleException(
                    'True/false questions must have exactly two options: Benar and Salah.'
                );
            }
        }

        return $normalized;
    }

    private function normalizeAnswers(array $answers): array
    {
        $normalized = [];

        foreach ($answers as $answer) {
            if (
                ! is_array($answer)
                || ! isset($answer['answer'])
                || ! is_string($answer['answer'])
                || trim($answer['answer']) === ''
            ) {
                throw new BusinessRuleException(
                    'Each accepted answer must contain a non-empty answer.'
                );
            }

            $caseSensitive = $answer['is_case_sensitive'] ?? false;

            if (! is_bool($caseSensitive)) {
                throw new BusinessRuleException(
                    'Answer is_case_sensitive must be a boolean.'
                );
            }

            $normalized[] = [
                'answer' => trim($answer['answer']),
                'is_case_sensitive' => $caseSensitive,
            ];
        }

        return $normalized;
    }

    private function normalizeHints(array $hints): array
    {
        $normalized = [];
        $positions = [];

        foreach ($hints as $index => $hint) {
            if (
                ! is_array($hint)
                || ! isset($hint['content'])
                || ! is_string($hint['content'])
                || trim($hint['content']) === ''
            ) {
                throw new BusinessRuleException(
                    'Each hint must contain non-empty content.'
                );
            }

            $isActive = $hint['is_active'] ?? true;

            if (! is_bool($isActive)) {
                throw new BusinessRuleException(
                    'Hint is_active must be a boolean.'
                );
            }

            $position = $hint['position'] ?? $index;
            $this->validatePosition($position, $positions, 'hint');

            $normalized[] = [
                'content' => trim($hint['content']),
                'is_active' => $isActive,
                'position' => $position,
            ];
        }

        return $normalized;
    }

    private function normalizeRubrics(array $rubrics): array
    {
        $normalized = [];
        $positions = [];

        foreach ($rubrics as $index => $rubric) {
            if (
                ! is_array($rubric)
                || ! isset($rubric['description'])
                || ! is_string($rubric['description'])
                || trim($rubric['description']) === ''
                || ! isset($rubric['points'])
                || ! is_numeric($rubric['points'])
                || (float) $rubric['points'] < 0
            ) {
                throw new BusinessRuleException(
                    'Each rubric must have a description and non-negative points.'
                );
            }

            $position = $rubric['position'] ?? $index;
            $this->validatePosition($position, $positions, 'rubric');

            $normalized[] = [
                'description' => trim($rubric['description']),
                'points' => $rubric['points'],
                'position' => $position,
            ];
        }

        return $normalized;
    }

    private function validatePosition(
        mixed $position,
        array &$positions,
        string $collection
    ): void {
        if (
            ! is_int($position)
            || $position < 0
            || $position > 32767
        ) {
            throw new BusinessRuleException(
                ucfirst($collection) . ' position must be a non-negative small integer.'
            );
        }

        if (in_array($position, $positions, true)) {
            throw new BusinessRuleException(
                ucfirst($collection) . ' positions must be unique.'
            );
        }

        $positions[] = $position;
    }

    private function validatePublishConfiguration(
        string $type,
        array $collections
    ): void {
        $options = $collections['options'];
        $answers = $collections['answers'];

        if (in_array($type, [
            'multiple_choice',
            'multiple_select',
            'true_false',
        ], true)) {
            if (count($options) < 2) {
                throw new BusinessRuleException(
                    'Published choice questions must have at least two options.'
                );
            }

            $correctCount = count(array_filter(
                $options,
                fn(array $option) => $option['is_correct']
            ));

            if ($type === 'multiple_choice' && $correctCount !== 1) {
                throw new BusinessRuleException(
                    'Multiple-choice questions must have exactly one correct option.'
                );
            }

            if ($type === 'multiple_select' && $correctCount < 2) {
                throw new BusinessRuleException(
                    'Multiple-select questions must have at least two correct options.'
                );
            }

            if ($type === 'true_false' && $correctCount !== 1) {
                throw new BusinessRuleException(
                    'True/false questions must have exactly one correct option.'
                );
            }
        }

        if ($type === 'short_answer' && $answers === []) {
            throw new BusinessRuleException(
                'Published short-answer questions must have at least one accepted answer.'
            );
        }
    }

    public function delete(Question $question, User $actor): void
    {
        DB::transaction(function () use ($question, $actor) {
            $question = Question::query()
                ->whereKey($question->id)
                ->lockForUpdate()
                ->firstOrFail();

            $shouldAudit = ExerciseQuestion::withTrashed()
                ->where('question_id', $question->id)
                ->exists();

            $oldValues = $this->questionAuditValues($question);

            $question->delete();

            if ($shouldAudit) {
                $this->recordQuestionChange(
                    question: $question,
                    actor: $actor,
                    action: 'deleted',
                    entityType: 'question',
                    entityId: $question->id,
                    oldValues: $oldValues,
                );
            }
        }, 3);
    }

    public function restore(Question $question, User $actor): Question
    {
        return DB::transaction(function () use ($question, $actor) {
            $question = Question::withTrashed()
                ->whereKey($question->id)
                ->lockForUpdate()
                ->firstOrFail();

            if (! $question->trashed()) {
                throw new BusinessRuleException(
                    'Question is not deleted.'
                );
            }

            $topic = Topic::query()
                ->whereKey($question->topic_id)
                ->lockForUpdate()
                ->first();

            if (! $topic || ! $topic->is_active) {
                throw new BusinessRuleException(
                    'Question must belong to an active topic.'
                );
            }

            $this->ensureAllowedValue(
                $question->type,
                self::TYPES,
                'question type'
            );

            $this->ensureAllowedValue(
                $question->difficulty,
                self::DIFFICULTIES,
                'question difficulty'
            );

            $this->ensureAllowedValue(
                $question->status,
                self::STATUSES,
                'question status'
            );

            if (
                ! is_string($question->content)
                || trim($question->content) === ''
                || ! is_numeric($question->points)
                || (float) $question->points <= 0
            ) {
                throw new BusinessRuleException(
                    'Question configuration is invalid.'
                );
            }

            $collections = [
                'options' => $question->options()
                    ->get()
                    ->map(fn($item) => [
                        'content' => $item->content,
                        'is_correct' => $item->is_correct,
                        'position' => $item->position,
                    ])->all(),

                'answers' => $question->answers()
                    ->get()
                    ->map(fn($item) => [
                        'answer' => $item->answer,
                        'is_case_sensitive' => $item->is_case_sensitive,
                    ])->all(),

                'hints' => $question->hints()
                    ->get()
                    ->map(fn($item) => [
                        'content' => $item->content,
                        'is_active' => $item->is_active,
                        'position' => $item->position,
                    ])->all(),

                'rubrics' => $question->rubrics()
                    ->get()
                    ->map(fn($item) => [
                        'description' => $item->description,
                        'points' => $item->points,
                        'position' => $item->position,
                    ])->all(),
            ];

            $this->validateCollectionCompatibility(
                $question->type,
                $collections
            );

            $collections['options'] = $this->normalizeOptions(
                $question->type,
                $collections['options']
            );

            $collections['answers'] = $this->normalizeAnswers(
                $collections['answers']
            );

            $collections['hints'] = $this->normalizeHints(
                $collections['hints']
            );

            $collections['rubrics'] = $this->normalizeRubrics(
                $collections['rubrics']
            );

            if ($question->status === 'published') {
                $this->validatePublishConfiguration(
                    $question->type,
                    $collections
                );
            }

            $shouldAudit = ExerciseQuestion::withTrashed()
                ->where('question_id', $question->id)
                ->exists();

            $question->restore();

            if ($shouldAudit) {
                $this->recordQuestionChange(
                    question: $question,
                    actor: $actor,
                    action: 'restored',
                    entityType: 'question',
                    entityId: $question->id,
                    newValues: $this->questionAuditValues($question),
                );
            }

            return $question->refresh()->load([
                'options',
                'answers',
                'hints',
                'rubrics',
            ]);
        }, 3);
    }
}
