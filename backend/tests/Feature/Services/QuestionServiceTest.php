<?php

namespace Tests\Feature\Services;

use App\Exceptions\BusinessRuleException;
use App\Models\Question;
use App\Models\Subject;
use App\Models\Topic;
use App\Models\User;
use App\Services\Question\QuestionService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use App\Models\Exercise;
use App\Models\ExerciseQuestion;
use App\Models\QuestionChangeLog;
use RuntimeException;
use Tests\TestCase;

class QuestionServiceTest extends TestCase
{
    use RefreshDatabase;

    private User $actor;

    private Topic $topic;

    private QuestionService $service;

    protected function setUp(): void
    {
        parent::setUp();

        $this->actor = User::factory()->create();

        $subject = Subject::query()->create([
            'name' => 'Matematika',
            'slug' => 'matematika',
            'is_active' => true,
            'position' => 0,
            'created_by' => $this->actor->id,
        ]);

        $this->topic = Topic::query()->create([
            'subject_id' => $subject->id,
            'name' => 'Aljabar',
            'slug' => 'aljabar',
            'is_active' => true,
            'position' => 0,
            'created_by' => $this->actor->id,
        ]);

        $this->service = app(QuestionService::class);
    }

    private function attachQuestionToExercise(Question $question): ExerciseQuestion
    {
        $exercise = Exercise::create([
            'created_by' => $this->actor->id,
            'mode' => 'practice',
            'purpose' => 'practice',
            'title' => 'Test Exercise',
            'status' => 'draft',
        ]);

        return ExerciseQuestion::create([
            'exercise_id' => $exercise->id,
            'question_id' => $question->id,
            'question_snapshot' => [],
            'points' => 1,
            'position' => 0,
            'hints_enabled' => false,
        ]);
    }



    public function test_it_creates_draft_question_without_answer_configuration(): void
    {
        $question = $this->service->create([
            'topic_id' => $this->topic->id,
            'type' => 'multiple_choice',
            'content' => 'Berapa hasil 1 + 1?',
            'difficulty' => 'easy',
        ], $this->actor);

        $this->assertInstanceOf(Question::class, $question);
        $this->assertSame('draft', $question->status);
        $this->assertSame($this->actor->id, $question->created_by);
        $this->assertSame('1.00', $question->points);

        $this->assertCount(0, $question->options);
        $this->assertCount(0, $question->answers);
    }

    public function test_it_creates_published_multiple_choice_question(): void
    {
        $question = $this->service->create([
            'topic_id' => $this->topic->id,
            'type' => 'multiple_choice',
            'content' => 'Berapa hasil 1 + 1?',
            'difficulty' => 'easy',
            'status' => 'published',
            'options' => [
                [
                    'content' => '1',
                    'is_correct' => false,
                ],
                [
                    'content' => '2',
                    'is_correct' => true,
                ],
            ],
            'hints' => [
                ['content' => 'Gunakan operasi penjumlahan.'],
            ],
        ], $this->actor);

        $this->assertSame('published', $question->status);
        $this->assertCount(2, $question->options);
        $this->assertCount(1, $question->hints);

        $this->assertSame(0, $question->options[0]->position);
        $this->assertSame(1, $question->options[1]->position);
        $this->assertTrue($question->options[1]->is_correct);
        $this->assertTrue($question->hints[0]->is_active);
    }

    public function test_it_creates_published_short_answer_question(): void
    {
        $question = $this->service->create([
            'topic_id' => $this->topic->id,
            'type' => 'short_answer',
            'content' => 'Berapa hasil 1 + 1?',
            'difficulty' => 'easy',
            'status' => 'published',
            'answers' => [
                ['answer' => '2'],
                [
                    'answer' => 'dua',
                    'is_case_sensitive' => false,
                ],
            ],
        ], $this->actor);

        $this->assertCount(2, $question->answers);
        $this->assertSame('2', $question->answers[0]->answer);
        $this->assertFalse($question->answers[0]->is_case_sensitive);
    }

    public function test_it_creates_true_false_question_with_fixed_options(): void
    {
        $question = $this->service->create([
            'topic_id' => $this->topic->id,
            'type' => 'true_false',
            'content' => 'Bilangan 2 adalah bilangan genap.',
            'difficulty' => 'easy',
            'status' => 'published',
            'options' => [
                ['content' => 'Benar', 'is_correct' => true],
                ['content' => 'Salah', 'is_correct' => false],
            ],
        ], $this->actor);

        $this->assertCount(2, $question->options);
        $this->assertSame('Benar', $question->options[0]->content);
        $this->assertSame('Salah', $question->options[1]->content);
    }

    public function test_it_creates_essay_question_with_rubrics(): void
    {
        $question = $this->service->create([
            'topic_id' => $this->topic->id,
            'type' => 'essay',
            'content' => 'Jelaskan pengertian aljabar.',
            'difficulty' => 'medium',
            'status' => 'published',
            'rubrics' => [
                [
                    'description' => 'Ketepatan konsep',
                    'points' => 5,
                ],
                [
                    'description' => 'Kelengkapan penjelasan',
                    'points' => 5,
                ],
            ],
        ], $this->actor);

        $this->assertCount(2, $question->rubrics);
        $this->assertSame(0, $question->rubrics[0]->position);
    }

    public function test_it_rejects_published_multiple_choice_without_exactly_one_correct_option(): void
    {
        $this->expectException(BusinessRuleException::class);

        $this->service->create([
            'topic_id' => $this->topic->id,
            'type' => 'multiple_choice',
            'content' => 'Berapa hasil 1 + 1?',
            'difficulty' => 'easy',
            'status' => 'published',
            'options' => [
                ['content' => '1', 'is_correct' => false],
                ['content' => '2', 'is_correct' => false],
            ],
        ], $this->actor);
    }

    public function test_it_rejects_published_short_answer_without_accepted_answer(): void
    {
        $this->expectException(BusinessRuleException::class);

        $this->service->create([
            'topic_id' => $this->topic->id,
            'type' => 'short_answer',
            'content' => 'Berapa hasil 1 + 1?',
            'difficulty' => 'easy',
            'status' => 'published',
        ], $this->actor);
    }

    public function test_it_rejects_options_for_short_answer_question(): void
    {
        $this->expectException(BusinessRuleException::class);

        $this->service->create([
            'topic_id' => $this->topic->id,
            'type' => 'short_answer',
            'content' => 'Berapa hasil 1 + 1?',
            'difficulty' => 'easy',
            'options' => [
                ['content' => '1'],
                ['content' => '2'],
            ],
        ], $this->actor);
    }

    public function test_it_rejects_inactive_topic(): void
    {
        $this->topic->update(['is_active' => false]);

        $this->expectException(BusinessRuleException::class);

        $this->service->create([
            'topic_id' => $this->topic->id,
            'type' => 'essay',
            'content' => 'Jelaskan aljabar.',
            'difficulty' => 'easy',
        ], $this->actor);
    }

    public function test_it_rolls_back_question_when_child_configuration_is_invalid(): void
    {
        try {
            $this->service->create([
                'topic_id' => $this->topic->id,
                'type' => 'multiple_choice',
                'content' => 'Berapa hasil 1 + 1?',
                'difficulty' => 'easy',
                'status' => 'published',
                'options' => [
                    ['content' => '1', 'is_correct' => false],
                    ['content' => '2', 'is_correct' => false],
                ],
            ], $this->actor);

            $this->fail('Expected BusinessRuleException was not thrown.');
        } catch (BusinessRuleException) {
            $this->assertDatabaseCount('questions', 0);
            $this->assertDatabaseCount('question_options', 0);
        }
    }

    public function test_it_updates_only_supplied_question_fields(): void
    {
        $question = $this->service->create([
            'topic_id' => $this->topic->id,
            'type' => 'multiple_choice',
            'content' => 'Pertanyaan lama',
            'difficulty' => 'easy',
            'options' => [
                ['content' => 'A', 'is_correct' => true],
                ['content' => 'B', 'is_correct' => false],
            ],
        ], $this->actor);

        $updated = $this->service->update($question, [
            'content' => 'Pertanyaan baru',
        ], $this->actor);

        $this->assertSame('Pertanyaan baru', $updated->content);
        $this->assertSame('multiple_choice', $updated->type);
        $this->assertSame('easy', $updated->difficulty);
        $this->assertSame('draft', $updated->status);
        $this->assertCount(2, $updated->options);
    }

    public function test_it_preserves_child_collections_not_supplied(): void
    {
        $question = $this->service->create([
            'topic_id' => $this->topic->id,
            'type' => 'multiple_choice',
            'content' => 'Pertanyaan',
            'difficulty' => 'easy',
            'options' => [
                ['content' => 'A', 'is_correct' => true],
                ['content' => 'B', 'is_correct' => false],
            ],
            'hints' => [
                ['content' => 'Petunjuk pertama'],
            ],
        ], $this->actor);

        $updated = $this->service->update($question, [
            'content' => 'Pertanyaan diperbarui',
        ], $this->actor);

        $this->assertCount(2, $updated->options);
        $this->assertCount(1, $updated->hints);
        $this->assertSame(
            'Petunjuk pertama',
            $updated->hints[0]->content
        );
    }

    public function test_it_replaces_supplied_child_collection_and_soft_deletes_old_items(): void
    {
        $question = $this->service->create([
            'topic_id' => $this->topic->id,
            'type' => 'multiple_choice',
            'content' => 'Pertanyaan',
            'difficulty' => 'easy',
            'options' => [
                ['content' => 'A', 'is_correct' => true],
                ['content' => 'B', 'is_correct' => false],
            ],
        ], $this->actor);

        $oldOptionIds = $question->options->pluck('id')->all();

        $updated = $this->service->update($question, [
            'options' => [
                ['content' => 'C', 'is_correct' => true],
                ['content' => 'D', 'is_correct' => false],
            ],
        ], $this->actor);

        $this->assertCount(2, $updated->options);
        $this->assertSame('C', $updated->options[0]->content);
        $this->assertSame('D', $updated->options[1]->content);

        foreach ($oldOptionIds as $id) {
            $this->assertSoftDeleted('question_options', [
                'id' => $id,
            ]);
        }

        $this->assertSame(
            4,
            $question->options()->withTrashed()->count()
        );
    }

    public function test_it_rejects_publishing_question_with_invalid_existing_configuration(): void
    {
        $question = $this->service->create([
            'topic_id' => $this->topic->id,
            'type' => 'multiple_choice',
            'content' => 'Pertanyaan',
            'difficulty' => 'easy',
            'options' => [
                ['content' => 'A', 'is_correct' => false],
                ['content' => 'B', 'is_correct' => false],
            ],
        ], $this->actor);

        try {
            $this->service->update($question, [
                'status' => 'published',
            ], $this->actor);

            $this->fail('Expected BusinessRuleException was not thrown.');
        } catch (BusinessRuleException) {
            $this->assertDatabaseHas('questions', [
                'id' => $question->id,
                'status' => 'draft',
            ]);
        }
    }

    public function test_it_rejects_changing_question_type_when_existing_children_are_incompatible(): void
    {
        $question = $this->service->create([
            'topic_id' => $this->topic->id,
            'type' => 'multiple_choice',
            'content' => 'Pertanyaan',
            'difficulty' => 'easy',
            'options' => [
                ['content' => 'A', 'is_correct' => true],
                ['content' => 'B', 'is_correct' => false],
            ],
        ], $this->actor);

        $this->expectException(BusinessRuleException::class);

        $this->service->update($question, [
            'type' => 'short_answer',
        ], $this->actor);
    }

    public function test_it_can_clear_child_collection_on_draft_question(): void
    {
        $question = $this->service->create([
            'topic_id' => $this->topic->id,
            'type' => 'multiple_choice',
            'content' => 'Pertanyaan',
            'difficulty' => 'easy',
            'options' => [
                ['content' => 'A', 'is_correct' => true],
                ['content' => 'B', 'is_correct' => false],
            ],
        ], $this->actor);

        $updated = $this->service->update($question, [
            'options' => [],
        ], $this->actor);

        $this->assertCount(0, $updated->options);
        $this->assertSame(
            2,
            $question->options()->withTrashed()->count()
        );
    }
    public function test_it_does_not_create_change_logs_for_unused_question(): void
    {
        $question = $this->service->create([
            'topic_id' => $this->topic->id,
            'type' => 'multiple_choice',
            'content' => 'Pertanyaan lama',
            'difficulty' => 'easy',
            'options' => [
                ['content' => 'A', 'is_correct' => true],
                ['content' => 'B', 'is_correct' => false],
            ],
        ], $this->actor);

        $this->service->update($question, [
            'content' => 'Pertanyaan baru',
        ], $this->actor);

        $this->assertDatabaseCount('question_change_logs', 0);
    }

    public function test_it_creates_audit_log_when_updating_used_question(): void
    {
        $question = $this->service->create([
            'topic_id' => $this->topic->id,
            'type' => 'multiple_choice',
            'content' => 'Pertanyaan lama',
            'difficulty' => 'easy',
            'options' => [
                ['content' => 'A', 'is_correct' => true],
                ['content' => 'B', 'is_correct' => false],
            ],
        ], $this->actor);

        $this->attachQuestionToExercise($question);

        $this->service->update($question, [
            'content' => 'Pertanyaan baru',
        ], $this->actor);

        $this->assertDatabaseHas('question_change_logs', [
            'question_id' => $question->id,
            'changed_by' => $this->actor->id,
            'action' => 'updated',
            'entity_type' => 'question',
            'old_values->content' => 'Pertanyaan lama',
            'new_values->content' => 'Pertanyaan baru',
        ]);
    }

    public function test_it_creates_audit_log_when_updating_question_used_in_soft_deleted_exercise_question(): void
    {
        $question = $this->service->create([
            'topic_id' => $this->topic->id,
            'type' => 'multiple_choice',
            'content' => 'Pertanyaan lama',
            'difficulty' => 'easy',
            'options' => [
                ['content' => 'A', 'is_correct' => true],
                ['content' => 'B', 'is_correct' => false],
            ],
        ], $this->actor);

        $exerciseQuestion = $this->attachQuestionToExercise($question);

        $exerciseQuestion->delete();

        $this->service->update($question, [
            'content' => 'Pertanyaan baru',
        ], $this->actor);

        $this->assertDatabaseHas('question_change_logs', [
            'question_id' => $question->id,
            'changed_by' => $this->actor->id,
            'action' => 'updated',
            'entity_type' => 'question',
            'old_values->content' => 'Pertanyaan lama',
            'new_values->content' => 'Pertanyaan baru',
        ]);
    }
    public function test_it_audits_option_replacement_for_used_question(): void
    {
        $question = $this->service->create([
            'topic_id' => $this->topic->id,
            'type' => 'multiple_choice',
            'content' => 'Pertanyaan',
            'difficulty' => 'easy',
            'options' => [
                ['content' => 'A', 'is_correct' => true],
                ['content' => 'B', 'is_correct' => false],
            ],
        ], $this->actor);

        $this->attachQuestionToExercise($question);

        $oldOptionIds = $question->options->pluck('id');

        $this->service->update($question, [
            'options' => [
                ['content' => 'C', 'is_correct' => true],
                ['content' => 'D', 'is_correct' => false],
            ],
        ], $this->actor);

        $this->assertDatabaseCount('question_change_logs', 4);

        foreach ($oldOptionIds as $id) {
            $this->assertDatabaseHas('question_change_logs', [
                'question_id' => $question->id,
                'action' => 'deleted',
                'entity_type' => 'question_option',
                'entity_id' => $id,
            ]);
        }

        $this->assertDatabaseHas('question_change_logs', [
            'question_id' => $question->id,
            'action' => 'created',
            'entity_type' => 'question_option',
            'new_values->content' => 'C',
        ]);

        $this->assertDatabaseHas('question_change_logs', [
            'question_id' => $question->id,
            'action' => 'created',
            'entity_type' => 'question_option',
            'new_values->content' => 'D',
        ]);
    }
    public function test_it_rolls_back_question_update_when_audit_log_creation_fails(): void
    {
        $question = $this->service->create([
            'topic_id' => $this->topic->id,
            'type' => 'multiple_choice',
            'content' => 'Pertanyaan lama',
            'difficulty' => 'easy',
            'options' => [
                ['content' => 'A', 'is_correct' => true],
                ['content' => 'B', 'is_correct' => false],
            ],
        ], $this->actor);

        $this->attachQuestionToExercise($question);

        QuestionChangeLog::creating(function () {
            throw new \RuntimeException('Simulated audit failure.');
        });

        try {
            $this->service->update($question, [
                'content' => 'Pertanyaan baru',
            ], $this->actor);

            $this->fail('Expected audit failure was not thrown.');
        } catch (\RuntimeException $exception) {
            $this->assertSame(
                'Simulated audit failure.',
                $exception->getMessage()
            );
        } finally {
            QuestionChangeLog::flushEventListeners();
        }

        $this->assertDatabaseHas('questions', [
            'id' => $question->id,
            'content' => 'Pertanyaan lama',
        ]);

        $this->assertDatabaseCount('question_change_logs', 0);
    }

    public function test_it_deletes_unused_question_without_audit_log(): void
    {
        $question = $this->service->create([
            'topic_id' => $this->topic->id,
            'type' => 'multiple_choice',
            'content' => 'Pertanyaan',
            'difficulty' => 'easy',
            'options' => [
                ['content' => 'A', 'is_correct' => true],
                ['content' => 'B', 'is_correct' => false],
            ],
        ], $this->actor);

        $this->service->delete($question, $this->actor);

        $this->assertSoftDeleted('questions', [
            'id' => $question->id,
        ]);

        $this->assertDatabaseCount('question_change_logs', 0);
    }

    public function test_it_audits_deletion_of_used_question(): void
    {
        $question = $this->service->create([
            'topic_id' => $this->topic->id,
            'type' => 'multiple_choice',
            'content' => 'Pertanyaan',
            'difficulty' => 'easy',
            'options' => [
                ['content' => 'A', 'is_correct' => true],
                ['content' => 'B', 'is_correct' => false],
            ],
        ], $this->actor);

        $this->attachQuestionToExercise($question);

        $this->service->delete($question, $this->actor);

        $this->assertSoftDeleted('questions', [
            'id' => $question->id,
        ]);

        $this->assertDatabaseHas('question_change_logs', [
            'question_id' => $question->id,
            'changed_by' => $this->actor->id,
            'action' => 'deleted',
            'entity_type' => 'question',
            'old_values->content' => 'Pertanyaan',
        ]);
    }

    public function test_it_restores_used_question_and_preserves_exercise_snapshot(): void
    {
        $question = $this->service->create([
            'topic_id' => $this->topic->id,
            'type' => 'multiple_choice',
            'content' => 'Pertanyaan',
            'difficulty' => 'easy',
            'options' => [
                ['content' => 'A', 'is_correct' => true],
                ['content' => 'B', 'is_correct' => false],
            ],
        ], $this->actor);

        $exerciseQuestion = $this->attachQuestionToExercise($question);

        $snapshot = [
            'content' => 'Snapshot pertanyaan lama',
            'type' => 'multiple_choice',
        ];

        $exerciseQuestion->update([
            'question_snapshot' => $snapshot,
        ]);

        $this->service->delete($question, $this->actor);

        $restored = $this->service->restore($question, $this->actor);

        $this->assertDatabaseHas('questions', [
            'id' => $question->id,
            'deleted_at' => null,
        ]);

        $this->assertSame($question->id, $restored->id);

        $this->assertDatabaseHas('question_change_logs', [
            'question_id' => $question->id,
            'changed_by' => $this->actor->id,
            'action' => 'restored',
            'entity_type' => 'question',
            'new_values->content' => 'Pertanyaan',
        ]);

        $this->assertDatabaseHas('exercise_questions', [
            'id' => $exerciseQuestion->id,
            'question_id' => $question->id,
            'question_snapshot' => json_encode($snapshot),
        ]);
    }

    public function test_it_rejects_restoring_question_with_inactive_topic(): void
    {
        $question = $this->service->create([
            'topic_id' => $this->topic->id,
            'type' => 'multiple_choice',
            'content' => 'Pertanyaan',
            'difficulty' => 'easy',
            'options' => [
                ['content' => 'A', 'is_correct' => true],
                ['content' => 'B', 'is_correct' => false],
            ],
        ], $this->actor);

        $this->service->delete($question, $this->actor);

        $this->topic->update([
            'is_active' => false,
        ]);

        $this->expectException(BusinessRuleException::class);

        $this->service->restore($question, $this->actor);
    }
    public function test_it_rolls_back_question_deletion_when_audit_creation_fails(): void
    {
        $question = $this->service->create([
            'topic_id' => $this->topic->id,
            'type' => 'multiple_choice',
            'content' => 'Pertanyaan',
            'difficulty' => 'medium',
            'points' => 10,
            'status' => 'draft',
            'options' => [
                ['content' => 'Pilihan A', 'is_correct' => true],
                ['content' => 'Pilihan B', 'is_correct' => false],
            ],
        ], $this->actor);

        $this->attachQuestionToExercise($question);

        QuestionChangeLog::creating(function () {
            throw new RuntimeException('Audit creation failed.');
        });

        try {
            $this->service->delete($question, $this->actor);
            $this->fail('Expected audit creation to fail.');
        } catch (RuntimeException $exception) {
            $this->assertSame('Audit creation failed.', $exception->getMessage());
        }

        $this->assertDatabaseHas('questions', [
            'id' => $question->id,
            'deleted_at' => null,
        ]);

        $this->assertDatabaseCount('question_change_logs', 0);
    }

    public function test_it_rolls_back_question_restoration_when_audit_creation_fails(): void
    {
        $question = $this->service->create([
            'topic_id' => $this->topic->id,
            'type' => 'multiple_choice',
            'content' => 'Pertanyaan',
            'difficulty' => 'medium',
            'points' => 10,
            'status' => 'draft',
            'options' => [
                ['content' => 'Pilihan A', 'is_correct' => true],
                ['content' => 'Pilihan B', 'is_correct' => false],
            ],
        ], $this->actor);

        $this->attachQuestionToExercise($question);

        // Create the deletion audit before testing restoration rollback.
        $this->service->delete($question, $this->actor);

        $auditCount = QuestionChangeLog::query()->count();

        QuestionChangeLog::creating(function () {
            throw new RuntimeException('Audit creation failed.');
        });

        try {
            $this->service->restore($question, $this->actor);
            $this->fail('Expected audit creation to fail.');
        } catch (RuntimeException $exception) {
            $this->assertSame('Audit creation failed.', $exception->getMessage());
        }

        $this->assertSoftDeleted('questions', [
            'id' => $question->id,
        ]);

        $this->assertDatabaseCount('question_change_logs', $auditCount);
    }

    public function test_it_does_not_update_a_deleted_question(): void
    {
        $question = $this->service->create([
            'topic_id' => $this->topic->id,
            'type' => 'multiple_choice',
            'content' => 'Pertanyaan',
            'difficulty' => 'medium',
            'points' => 10,
            'status' => 'draft',
            'options' => [
                ['content' => 'Pilihan A', 'is_correct' => true],
                ['content' => 'Pilihan B', 'is_correct' => false],
            ],
        ], $this->actor);

        $this->service->delete($question, $this->actor);

        $this->expectException(
            \Illuminate\Database\Eloquent\ModelNotFoundException::class
        );

        $this->service->update(
            $question,
            ['content' => 'Konten baru'],
            $this->actor,
        );
    }

    public function test_it_rejects_restoring_an_active_question(): void
    {
        $question = $this->service->create([
            'topic_id' => $this->topic->id,
            'type' => 'multiple_choice',
            'content' => 'Pertanyaan',
            'difficulty' => 'medium',
            'points' => 10,
            'status' => 'draft',
            'options' => [
                ['content' => 'Pilihan A', 'is_correct' => true],
                ['content' => 'Pilihan B', 'is_correct' => false],
            ],
        ], $this->actor);

        $this->expectException(BusinessRuleException::class);
        $this->expectExceptionMessage('Question is not deleted.');

        $this->service->restore($question, $this->actor);
    }
}
