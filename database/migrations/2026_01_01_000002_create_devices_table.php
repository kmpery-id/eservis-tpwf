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
        Schema::create('devices', function (Blueprint $table) {
            $table->id();
            $table->foreignId('customer_id')->constrained('customers')->restrictOnDelete();
            $table->string('device_type', 100);
            $table->string('brand', 100);
            $table->string('model', 150);
            $table->string('serial_number', 150)->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->index('customer_id', 'idx_devices_customer');
            $table->index('serial_number', 'idx_devices_serial');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('devices');
    }
};
