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
        Schema::create('services', function (Blueprint $table) {
            $table->id();
            $table->string('service_code', 50)->unique();
            $table->string('public_token', 64)->unique();
            $table->foreignId('customer_id')->constrained('customers')->restrictOnDelete();
            $table->foreignId('device_id')->constrained('devices')->restrictOnDelete();
            $table->string('service_type', 100)->default('Service Umum');
            $table->foreignId('technician_id')->nullable()->constrained('users')->nullOnDelete();
            $table->text('complaint');
            $table->text('condition_received');
            $table->text('accessories')->nullable();
            $table->string('status', 40);
            $table->unsignedBigInteger('estimated_cost')->default(0);
            $table->string('estimated_completion', 100)->nullable();
            $table->boolean('wa_notify')->default(true);
            $table->dateTime('received_at')->useCurrent();
            $table->dateTime('completed_at')->nullable();
            $table->dateTime('picked_up_at')->nullable();
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->timestamps();

            $table->index('customer_id', 'idx_services_customer');
            $table->index('device_id', 'idx_services_device');
            $table->index('technician_id', 'idx_services_technician');
            $table->index('status', 'idx_services_status');
            $table->index('received_at', 'idx_services_received');
        });

        if (in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
            DB::statement(<<<'SQL'
                ALTER TABLE services
                ADD CONSTRAINT chk_services_status CHECK (status IN (
                    'MASUK', 'DICEK', 'MENUNGGU_REVIEW_ADMIN', 'MENUNGGU_PERSETUJUAN',
                    'PROSES', 'MENUNGGU_SPAREPART', 'SELESAI', 'MENUNGGU_DIAMBIL',
                    'DIAMBIL', 'DITOLAK_PELANGGAN', 'DIBATALKAN', 'CLAIM_GARANSI'
                ))
            SQL);
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('services');
    }
};
