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
        Schema::create('customer_approval_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('approval_id')->constrained('customer_approvals')->cascadeOnDelete();
            $table->foreignId('service_item_id')->constrained('service_items')->restrictOnDelete();
            $table->string('item_type_snapshot', 20);
            $table->string('item_name_snapshot');
            $table->unsignedInteger('qty_snapshot');
            $table->text('description_snapshot')->nullable();
            $table->unsignedBigInteger('unit_price_snapshot')->nullable();
            $table->unsignedBigInteger('subtotal_snapshot')->nullable();
            $table->string('decision', 30);
        });

        if (in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
            DB::statement(<<<'SQL'
                ALTER TABLE customer_approval_items
                ADD CONSTRAINT chk_approval_items_type CHECK (item_type_snapshot IN ('COMPONENT', 'SERVICE')),
                ADD CONSTRAINT chk_approval_items_decision CHECK (decision IN ('APPROVED', 'REJECTED', 'REVISION_REQUESTED')),
                ADD CONSTRAINT chk_approval_items_pricing CHECK (
                    (item_type_snapshot = 'COMPONENT' AND unit_price_snapshot IS NULL AND subtotal_snapshot IS NULL)
                    OR
                    (item_type_snapshot = 'SERVICE' AND unit_price_snapshot IS NOT NULL AND subtotal_snapshot IS NOT NULL)
                )
            SQL);
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('customer_approval_items');
    }
};
