<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('student_answers', function (Blueprint $table) {
            $table->id();

            $table->foreignId('exercise_assignment_id')
                ->constrained('exercise_assignments')
                ->restrictOnDelete();

            $table->foreignId('exercise_question_id')
                ->constrained('exercise_questions')
                ->restrictOnDelete();

            $table->jsonb('answer');

            $table->boolean('is_correct')->nullable();

            $table->decimal('earned_points', 8, 2)->nullable();

            $table->text('feedback')->nullable();

            $table->foreignId('graded_by')
                ->nullable()
                ->constrained('users')
                ->restrictOnDelete();

            $table->timestampTz('graded_at')->nullable();

            $table->timestampsTz();
            $table->softDeletesTz();

            $table->index('exercise_assignment_id');
            $table->index('exercise_question_id');
            $table->index('graded_by');
        });

        DB::statement("
            ALTER TABLE student_answers
            ADD CONSTRAINT student_answers_earned_points_check
            CHECK (earned_points IS NULL OR earned_points >= 0)
        ");

        DB::statement("
            CREATE UNIQUE INDEX student_answers_assignment_question_unique
            ON student_answers (exercise_assignment_id, exercise_question_id)
        ");
    }

    public function down(): void
    {
        Schema::dropIfExists('student_answers');
    }
};
