<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('topics', function (Blueprint $table) {
            $table->id();
            $table->foreignId('subject_id')
                ->constrained('subjects')
                ->restrictOnDelete();

            $table->unsignedBigInteger('parent_id')->nullable();

            $table->string('name', 150);
            $table->string('slug', 180);
            $table->text('description')->nullable();
            $table->boolean('is_active')->default(true);
            $table->smallInteger('position')->default(0);

            $table->foreignId('created_by')
                ->constrained('users')
                ->restrictOnDelete();

            $table->timestampsTz();
            $table->softDeletesTz();

            $table->unique(
                ['id', 'subject_id'],
                'topics_id_subject_unique'
            );

            $table->foreign(
                ['parent_id', 'subject_id'],
                'topics_parent_subject_foreign'
            )->references(['id', 'subject_id'])
                ->on('topics')
                ->restrictOnDelete();

            $table->index('subject_id');
            $table->index('created_by');
        });

        DB::statement("
            CREATE UNIQUE INDEX topics_slug_unique_active
            ON topics (subject_id, parent_id, slug) NULLS NOT DISTINCT
            WHERE deleted_at IS NULL
        ");
    }

    public function down(): void
    {
        DB::statement('DROP INDEX IF EXISTS topics_slug_unique_active');

        Schema::dropIfExists('topics');
    }
};