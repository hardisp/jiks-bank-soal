<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('question_change_logs', function (Blueprint $table) {
            $table->id();

            $table->foreignId('question_id')
                ->constrained('questions')
                ->restrictOnDelete();

            $table->foreignId('changed_by')
                ->constrained('users')
                ->restrictOnDelete();

            $table->string('action', 30);
            $table->string('entity_type', 100);
            $table->unsignedBigInteger('entity_id')->nullable();

            $table->jsonb('old_values')->nullable();
            $table->jsonb('new_values')->nullable();

            $table->text('reason')->nullable();

            $table->timestampTz('created_at')->useCurrent();

            $table->index('question_id');
            $table->index('changed_by');
            $table->index(['entity_type', 'entity_id']);
            $table->index('action');
        });

        DB::statement("
            ALTER TABLE question_change_logs
            ADD CONSTRAINT question_change_logs_action_check
            CHECK (
                action IN ('created', 'updated', 'deleted', 'restored')
            )
        ");
    }

    public function down(): void
    {
        Schema::dropIfExists('question_change_logs');
    }
};
