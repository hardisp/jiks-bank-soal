<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('exercises', function (Blueprint $table) {
            $table->id();

            $table->foreignId('created_by')
                ->constrained('users')
                ->restrictOnDelete();

            $table->string('mode', 20);
            $table->string('purpose', 20);
            $table->string('title', 255);
            $table->string('status', 20)->default('draft');

            $table->decimal('total_points', 10, 2)->default(0);

            $table->boolean('shuffle_questions')->default(false);
            $table->boolean('shuffle_options')->default(false);

            $table->boolean('show_results')->default(true);
            $table->boolean('show_correct_answers')->default(false);
            $table->boolean('show_explanations')->default(false);

            $table->jsonb('selection_config')->nullable();

            $table->timestampsTz();
            $table->softDeletesTz();

            $table->index(['mode', 'purpose', 'status']);
            $table->index('created_by');
        });

        \Illuminate\Support\Facades\DB::statement("
            ALTER TABLE exercises
            ADD CONSTRAINT exercises_mode_check
            CHECK (mode IN ('practice', 'assignment'))
        ");

        \Illuminate\Support\Facades\DB::statement("
            ALTER TABLE exercises
            ADD CONSTRAINT exercises_purpose_check
            CHECK (purpose IN ('practice', 'assessment'))
        ");

        \Illuminate\Support\Facades\DB::statement("
            ALTER TABLE exercises
            ADD CONSTRAINT exercises_status_check
            CHECK (status IN ('draft', 'published', 'archived', 'cancelled'))
        ");

        \Illuminate\Support\Facades\DB::statement("
            ALTER TABLE exercises
            ADD CONSTRAINT exercises_mode_purpose_check
            CHECK (
                (mode = 'practice' AND purpose = 'practice')
                OR
                (mode = 'assignment' AND purpose IN ('practice', 'assessment'))
            )
        ");

        \Illuminate\Support\Facades\DB::statement("
            ALTER TABLE exercises
            ADD CONSTRAINT exercises_total_points_check
            CHECK (total_points >= 0)
        ");
    }

    public function down(): void
    {
        Schema::dropIfExists('exercises');
    }
};
