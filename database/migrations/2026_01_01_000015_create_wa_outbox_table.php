<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('wa_outbox', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('service_id')->nullable()->constrained('services')->cascadeOnDelete();
            $table->string('event_type', 30);
            $table->string('dedupe_key', 120)->unique();
            $table->string('recipient_phone', 30);
            $table->string('recipient_name', 150)->nullable();
            $table->longText('payload_json');
            $table->string('status', 20)->default('PENDING');
            $table->unsignedInteger('attempts')->default(0);
            $table->dateTime('next_attempt_at')->nullable();
            $table->text('last_error')->nullable();
            $table->string('sent_to', 30)->nullable();
            $table->longText('rendered_text')->nullable();
            $table->string('wa_message_id', 120)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('created_at')->useCurrent();
            $table->dateTime('sent_at')->nullable();

            $table->index(['status', 'next_attempt_at'], 'idx_wa_outbox_status');
            $table->index('service_id', 'idx_wa_outbox_service');
        });

        if (in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
            DB::statement(<<<'SQL'
                ALTER TABLE wa_outbox
                ADD CONSTRAINT chk_wa_outbox_event_type CHECK (event_type IN ('INTAKE', 'READY_FOR_PICKUP', 'PICKUP', 'TEST', 'CONTACT')),
                ADD CONSTRAINT chk_wa_outbox_status CHECK (status IN ('PENDING', 'SENDING', 'SENT', 'FAILED'))
            SQL);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('wa_outbox');
    }
};
