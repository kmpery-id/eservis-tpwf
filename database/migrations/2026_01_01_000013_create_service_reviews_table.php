<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('service_reviews', function (Blueprint $table) {
            $table->id();
            $table->foreignId('service_id')->unique()->constrained('services')->cascadeOnDelete();
            $table->unsignedTinyInteger('rating');
            $table->string('resolution', 30)->nullable();
            $table->string('admin_service', 30)->nullable();
            $table->text('comment')->nullable();
            $table->foreignId('technician_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('created_at')->nullable()->useCurrent();

            $table->index('created_at', 'idx_service_reviews_created');
        });

        if (in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
            DB::statement(<<<'SQL'
                ALTER TABLE service_reviews
                ADD CONSTRAINT chk_service_reviews_rating CHECK (rating BETWEEN 1 AND 5),
                ADD CONSTRAINT chk_service_reviews_resolution CHECK (resolution IS NULL OR resolution IN ('RESOLVED', 'PARTIAL', 'UNRESOLVED')),
                ADD CONSTRAINT chk_service_reviews_admin_service CHECK (admin_service IS NULL OR admin_service IN ('GOOD', 'FAIR', 'POOR'))
            SQL);
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('service_reviews');
    }
};
