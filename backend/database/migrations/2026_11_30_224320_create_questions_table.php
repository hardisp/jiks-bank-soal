<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('questions', function (Blueprint $table) {
            $table->id();

            $table->foreignId('topic_id')
                ->constrained('topics')
                ->restrictOnDelete();

            $table->string('type', 30);
            $table->text('content');
            $table->text('explanation')->nullable();
            $table->string('difficulty', 20);
            $table->decimal('points', 8, 2)->default(1.00);
            $table->string('status', 20)->default('draft');

            $table->foreignId('created_by')
                ->constrained('users')
                ->restrictOnDelete();

            $table->timestampsTz();
            $table->softDeletesTz();

            $table->index(
                ['topic_id', 'status', 'difficulty'],
                'questions_topic_status_difficulty_index'
            );

            $table->index('created_by');
        });
        
        DB::statement("
            ALTER TABLE questions
            ADD CONSTRAINT questions_type_check
            CHECK (type IN (
                'multiple_choice',
                'multiple_select',
                'true_false',
                'short_answer',
                'essay'
            ))
        ");

        DB::statement("
            ALTER TABLE questions
            ADD CONSTRAINT questions_difficulty_check
            CHECK (difficulty IN ('easy', 'medium', 'hard'))
        ");

        DB::statement("
            ALTER TABLE questions
            ADD CONSTRAINT questions_status_check
            CHECK (status IN ('draft', 'published', 'archived'))
        ");

        DB::statement("
            ALTER TABLE questions
            ADD CONSTRAINT questions_points_check
            CHECK (points > 0)
        ");
    }

    public function down(): void
    {
        Schema::dropIfExists('questions');
    }
};
