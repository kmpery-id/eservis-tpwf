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
        Schema::create('customer_approvals', function (Blueprint $table) {
            $table->id();
            $table->foreignId('service_id')->constrained('services')->cascadeOnDelete();
            $table->string('approval_code', 50)->nullable();
            $table->string('status', 30);
            $table->text('note')->nullable();
            $table->json('proposal_snapshot_json')->nullable();
            $table->unsignedBigInteger('total_service_cost_snapshot')->default(0);
            $table->foreignId('confirmed_by')->constrained('users')->restrictOnDelete();
            $table->string('confirmation_source', 30)->default('ADMIN');
            $table->dateTime('confirmed_at')->useCurrent();
            $table->timestamp('created_at')->nullable()->useCurrent();

            $table->index('service_id', 'idx_approvals_service');
        });

        if (in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
            DB::statement(<<<'SQL'
                ALTER TABLE customer_approvals
                ADD CONSTRAINT chk_customer_approvals_status CHECK (status IN ('APPROVED', 'REJECTED', 'REVISION_REQUESTED')),
                ADD CONSTRAINT chk_customer_approvals_source CHECK (confirmation_source IN ('ADMIN', 'CUSTOMER_TRACKING'))
            SQL);
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('customer_approvals');
    }
};
