<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('grading_logs', function (Blueprint $table) {
            $table->id();

            $table->foreignId('student_answer_id')
                ->constrained('student_answers')
                ->restrictOnDelete();

            $table->foreignId('graded_by')
                ->nullable()
                ->constrained('users')
                ->restrictOnDelete();

            $table->string('event_type', 20);

            $table->decimal('previous_points', 8, 2)->nullable();
            $table->decimal('new_points', 8, 2);

            $table->boolean('previous_is_correct')->nullable();
            $table->boolean('new_is_correct')->nullable();

            $table->text('previous_feedback')->nullable();
            $table->text('new_feedback')->nullable();

            $table->text('reason')->nullable();

            $table->timestampTz('created_at')->useCurrent();

            $table->index('student_answer_id');
            $table->index('graded_by');
            $table->index('event_type');
        });

        DB::statement("
            ALTER TABLE grading_logs
            ADD CONSTRAINT grading_logs_event_type_check
            CHECK (event_type IN ('initial', 'correction'))
        ");

        DB::statement("
            ALTER TABLE grading_logs
            ADD CONSTRAINT grading_logs_previous_points_check
            CHECK (previous_points IS NULL OR previous_points >= 0)
        ");

        DB::statement("
            ALTER TABLE grading_logs
            ADD CONSTRAINT grading_logs_new_points_check
            CHECK (new_points >= 0)
        ");

        DB::statement("
            ALTER TABLE grading_logs
            ADD CONSTRAINT grading_logs_reason_check
            CHECK (
                (event_type = 'initial' AND reason IS NULL)
                OR
                (event_type = 'correction' AND reason IS NOT NULL AND length(trim(reason)) > 0)
            )
        ");
    }

    public function down(): void
    {
        Schema::dropIfExists('grading_logs');
    }
};