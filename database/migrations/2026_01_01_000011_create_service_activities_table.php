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
        Schema::create('service_activities', function (Blueprint $table) {
            $table->id();
            $table->foreignId('service_id')->constrained('services')->cascadeOnDelete();
            $table->string('activity_type', 30);
            $table->text('note');
            $table->unsignedInteger('duration_minutes')->nullable();
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->timestamp('created_at')->nullable()->useCurrent();

            $table->index('service_id', 'idx_service_activities_service');
        });

        if (in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
            DB::statement(<<<'SQL'
                ALTER TABLE service_activities
                ADD CONSTRAINT chk_service_activities_type CHECK (activity_type IN ('INTAKE', 'WORK_PROGRESS', 'HANDOVER')),
                ADD CONSTRAINT chk_service_activities_duration CHECK (duration_minutes IS NULL OR duration_minutes > 0)
            SQL);
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('service_activities');
    }
};
