<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('exercise_assignments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('exercise_id')
                ->constrained('exercises')
                ->restrictOnDelete();

            $table->foreignId('user_id')
                ->constrained('users')
                ->restrictOnDelete();

            $table->string('status', 20)->default('assigned');

            $table->timestampTz('available_from')->nullable();
            $table->timestampTz('due_at')->nullable();

            $table->unsignedInteger('duration_minutes')->default(1);
            $table->timestampTz('started_at')->nullable();
            $table->timestampTz('submitted_at')->nullable();
            $table->timestampTz('finished_at')->nullable();

            $table->decimal('earned_points', 10, 2)->nullable();
            $table->decimal('score', 5, 2)->nullable();

            $table->timestampsTz();
            $table->softDeletesTz();

            $table->index(['user_id', 'status']);
            $table->index(['exercise_id', 'status']);
            $table->index('available_from');
            $table->index('due_at');
        });

        DB::statement("
            ALTER TABLE exercise_assignments
            ADD CONSTRAINT exercise_assignments_status_check
            CHECK (
                status IN (
                    'assigned',
                    'in_progress',
                    'submitted',
                    'graded',
                    'overdue'
                )
            )
        ");

        DB::statement("
            ALTER TABLE exercise_assignments
            ADD CONSTRAINT exercise_assignments_duration_check
            CHECK (duration_minutes IS NULL OR duration_minutes > 0)
        ");

        DB::statement("
            ALTER TABLE exercise_assignments
            ADD CONSTRAINT exercise_assignments_earned_points_check
            CHECK (earned_points IS NULL OR earned_points >= 0)
        ");

        DB::statement("
            ALTER TABLE exercise_assignments
            ADD CONSTRAINT exercise_assignments_score_check
            CHECK (score IS NULL OR (score >= 0 AND score <= 100))
        ");

        DB::statement("
            ALTER TABLE exercise_assignments
            ADD CONSTRAINT exercise_assignments_availability_check
            CHECK (
                available_from IS NULL
                OR due_at IS NULL
                OR due_at > available_from
            )
        ");

        DB::statement("
            CREATE UNIQUE INDEX exercise_assignments_exercise_user_unique
            ON exercise_assignments (exercise_id, user_id)
        ");
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('exercise_assignments');
    }
};
