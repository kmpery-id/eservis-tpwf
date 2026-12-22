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
        Schema::create('payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('service_id')->constrained('services')->cascadeOnDelete();
            $table->unsignedBigInteger('amount');
            $table->string('payment_type', 30);
            $table->string('payment_method', 30);
            $table->text('note')->nullable();
            $table->foreignId('received_by')->constrained('users')->restrictOnDelete();
            $table->dateTime('paid_at')->useCurrent();
            $table->timestamp('created_at')->nullable()->useCurrent();

            $table->index('service_id', 'idx_payments_service');
            $table->index('paid_at', 'idx_payments_paid_at');
        });

        if (in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
            DB::statement(<<<'SQL'
                ALTER TABLE payments
                ADD CONSTRAINT chk_payments_amount CHECK (amount > 0),
                ADD CONSTRAINT chk_payments_type CHECK (payment_type IN ('DP', 'PAYMENT', 'FINAL_PAYMENT', 'REFUND')),
                ADD CONSTRAINT chk_payments_method CHECK (payment_method IN ('CASH', 'TRANSFER', 'QRIS'))
            SQL);
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('payments');
    }
};
