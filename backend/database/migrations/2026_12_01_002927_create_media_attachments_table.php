<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('media_attachments', function (Blueprint $table) {
            $table->id();

            $table->foreignId('media_id')
                ->constrained('media')
                ->restrictOnDelete();

            $table->string('attachable_type', 255);
            $table->unsignedBigInteger('attachable_id');
            $table->string('collection', 50);
            $table->smallInteger('position')->default(0);

            $table->timestampsTz();
            $table->softDeletesTz();

            $table->index(
                ['attachable_type', 'attachable_id'],
                'media_attachments_attachable_index'
            );

            $table->index('media_id');
        });

        DB::statement("
            ALTER TABLE media_attachments
            ADD CONSTRAINT media_attachments_position_check
            CHECK (position >= 0)
        ");
    }

    public function down(): void
    {
        Schema::dropIfExists('media_attachments');
    }
};
