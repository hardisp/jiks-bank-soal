
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('exercise_assignments', function (Blueprint $table) {
            $table->unsignedInteger('duration_minutes')
                ->nullable()
                ->default(null)
                ->change();
        });
    }

    public function down(): void
    {
        Schema::table('exercise_assignments', function (Blueprint $table) {
            $table->unsignedInteger('duration_minutes')
                ->default(1)
                ->nullable(false)
                ->change();
        });
    }
};
