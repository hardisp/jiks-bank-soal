<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('question_options', function (Blueprint $table) {
            $table->id();

            $table->foreignId('question_id')
                ->constrained('questions')
                ->restrictOnDelete();

            $table->text('content');
            $table->boolean('is_correct')->default(false);
            $table->smallInteger('position')->default(0);

            $table->timestampsTz();
            $table->softDeletesTz();

            $table->index('question_id');
        });

        DB::statement("
            CREATE UNIQUE INDEX question_options_position_unique_active
            ON question_options (question_id, position)
            WHERE deleted_at IS NULL
        ");

        DB::statement("
            ALTER TABLE question_options
            ADD CONSTRAINT question_options_position_check
            CHECK (position >= 0)
        ");
    }

    public function down(): void
    {
        Schema::dropIfExists('question_options');
    }
};