<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration {
    public function up(): void
    {
        DB::statement("
            ALTER TABLE exercise_assignments
            DROP CONSTRAINT exercise_assignments_status_check
        ");

        DB::table('exercise_assignments')
            ->where('status', 'overdue')
            ->update(['status' => 'cancelled']);

        DB::statement("
            ALTER TABLE exercise_assignments
            ADD CONSTRAINT exercise_assignments_status_check
            CHECK (
                status IN (
                    'assigned',
                    'in_progress',
                    'submitted',
                    'graded',
                    'cancelled'
                )
            )
        ");
    }

    public function down(): void
    {
        DB::statement("
            ALTER TABLE exercise_assignments
            DROP CONSTRAINT exercise_assignments_status_check
        ");

        DB::table('exercise_assignments')
            ->where('status', 'cancelled')
            ->update(['status' => 'overdue']);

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
    }
};