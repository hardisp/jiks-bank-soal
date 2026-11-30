<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('question_rubrics', function (Blueprint $table) {
            $table->id();

            $table->foreignId('question_id')
                ->constrained('questions')
                ->restrictOnDelete();

            $table->text('description');
            $table->decimal('points', 8, 2);
            $table->smallInteger('position')->default(0);

            $table->timestampsTz();
            $table->softDeletesTz();

            $table->index('question_id');
        });

        DB::statement("
            CREATE UNIQUE INDEX question_rubrics_position_unique_active
            ON question_rubrics (question_id, position)
            WHERE deleted_at IS NULL
        ");

        DB::statement("
            ALTER TABLE question_rubrics
            ADD CONSTRAINT question_rubrics_points_check
            CHECK (points >= 0)
        ");

        DB::statement("
            ALTER TABLE question_rubrics
            ADD CONSTRAINT question_rubrics_position_check
            CHECK (position >= 0)
        ");
    }

    public function down(): void
    {
        Schema::dropIfExists('question_rubrics');
    }
};