<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('service_activity_photos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('activity_id')->constrained('service_activities')->cascadeOnDelete();
            $table->string('stored_name')->unique();
            $table->string('original_name')->nullable();
            $table->string('mime_type', 100);
            $table->unsignedBigInteger('size_bytes');
            $table->string('public_token', 64)->unique();
            $table->timestamp('created_at')->nullable()->useCurrent();

            $table->index('activity_id', 'idx_service_activity_photos_activity');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('service_activity_photos');
    }
};
