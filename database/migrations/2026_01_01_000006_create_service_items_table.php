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
        Schema::create('service_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('service_id')->constrained('services')->cascadeOnDelete();
            $table->foreignId('diagnosis_id')->nullable()->constrained('diagnoses')->nullOnDelete();
            $table->string('item_type', 20);
            $table->string('item_name');
            $table->text('description')->nullable();
            $table->unsignedInteger('qty');
            $table->unsignedBigInteger('unit_price')->nullable();
            $table->unsignedBigInteger('subtotal')->nullable();
            $table->string('created_by_role', 30);
            $table->string('approval_status', 30)->default('PENDING');
            $table->boolean('is_locked')->default(false);
            $table->timestamps();

            $table->index('service_id', 'idx_service_items_service');
            $table->index('diagnosis_id', 'idx_service_items_diagnosis');
        });

        if (in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
            DB::statement(<<<'SQL'
                ALTER TABLE service_items
                ADD CONSTRAINT chk_service_items_type CHECK (item_type IN ('COMPONENT', 'SERVICE')),
                ADD CONSTRAINT chk_service_items_qty CHECK (qty > 0),
                ADD CONSTRAINT chk_service_items_role CHECK (created_by_role IN ('ADMIN_SERVICE', 'TEKNISI')),
                ADD CONSTRAINT chk_service_items_approval_status CHECK (approval_status IN ('PENDING', 'APPROVED', 'REJECTED', 'REVISION_REQUESTED')),
                ADD CONSTRAINT chk_service_items_pricing CHECK (
                    (item_type = 'COMPONENT' AND unit_price IS NULL AND subtotal IS NULL)
                    OR
                    (item_type = 'SERVICE' AND unit_price IS NOT NULL AND subtotal IS NOT NULL AND subtotal = qty * unit_price)
                )
            SQL);
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('service_items');
    }
};
