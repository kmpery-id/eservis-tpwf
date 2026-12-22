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
        Schema::create('diagnoses', function (Blueprint $table) {
            $table->id();
            $table->foreignId('service_id')->constrained('services')->cascadeOnDelete();
            $table->foreignId('technician_id')->constrained('users')->restrictOnDelete();
            $table->text('diagnosis');
            $table->text('damage_found')->nullable();
            $table->text('recommended_action')->nullable();
            $table->text('technician_note')->nullable();
            $table->string('submission_status', 30)->default('DRAFT');
            $table->timestamp('created_at')->nullable()->useCurrent();
            $table->dateTime('submitted_at')->nullable();
            $table->dateTime('reviewed_at')->nullable();

            $table->index('service_id', 'idx_diagnoses_service');
            $table->index('technician_id', 'idx_diagnoses_technician');
        });

        if (in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
            DB::statement("ALTER TABLE diagnoses ADD CONSTRAINT chk_diagnoses_submission_status CHECK (submission_status IN ('DRAFT', 'SUBMITTED', 'REVIEWED'))");
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('diagnoses');
    }
};
