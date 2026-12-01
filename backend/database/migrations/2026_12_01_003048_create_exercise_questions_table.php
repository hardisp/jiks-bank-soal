<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('exercise_questions', function (Blueprint $table) {
            $table->id();

            $table->foreignId('exercise_id')
                ->constrained('exercises')
                ->restrictOnDelete();

            $table->foreignId('question_id')
                ->nullable()
                ->constrained('questions')
                ->nullOnDelete();

            $table->jsonb('question_snapshot');

            $table->decimal('points', 8, 2);

            $table->smallInteger('position');

            $table->boolean('hints_enabled')->default(false);

            $table->timestampsTz();
            $table->softDeletesTz();

            $table->index('exercise_id');
            $table->index('question_id');
        });

        DB::statement("
            ALTER TABLE exercise_questions
            ADD CONSTRAINT exercise_questions_points_check
            CHECK (points > 0)
        ");

        DB::statement("
            ALTER TABLE exercise_questions
            ADD CONSTRAINT exercise_questions_position_check
            CHECK (position >= 0)
        ");

        DB::statement("
            CREATE UNIQUE INDEX exercise_questions_position_unique_active
            ON exercise_questions (exercise_id, position)
            WHERE deleted_at IS NULL
        ");
    }

    public function down(): void
    {
        Schema::dropIfExists('exercise_questions');
    }
};
