<?php

namespace Tests\Feature\Database;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class SchemaMigrationTest extends TestCase
{
    use RefreshDatabase;

    public function test_all_domain_tables_and_key_columns_exist(): void
    {
        $expectedTables = [
            'users' => [
                'id', 'name', 'username', 'email', 'password', 'role',
                'is_active', 'session_version', 'last_login_at',
                'session_expires_at', 'session_last_seen_at',
            ],
            'customers' => ['id', 'name', 'phone', 'normalized_phone', 'address'],
            'devices' => ['id', 'customer_id', 'device_type', 'brand', 'model', 'serial_number', 'notes'],
            'service_counters' => ['year', 'last_number', 'updated_at'],
            'services' => [
                'id', 'service_code', 'public_token', 'customer_id', 'device_id',
                'service_type', 'technician_id', 'complaint', 'condition_received',
                'accessories', 'status', 'estimated_cost', 'estimated_completion',
                'wa_notify', 'received_at', 'completed_at', 'picked_up_at', 'created_by',
            ],
            'diagnoses' => [
                'id', 'service_id', 'technician_id', 'diagnosis', 'damage_found',
                'recommended_action', 'technician_note', 'submission_status',
                'created_at', 'submitted_at', 'reviewed_at',
            ],
            'service_items' => [
                'id', 'service_id', 'diagnosis_id', 'item_type', 'item_name',
                'description', 'qty', 'unit_price', 'subtotal', 'created_by_role',
                'approval_status', 'is_locked',
            ],
            'customer_approvals' => [
                'id', 'service_id', 'approval_code', 'status', 'note',
                'proposal_snapshot_json', 'total_service_cost_snapshot',
                'confirmed_by', 'confirmation_source', 'confirmed_at', 'created_at',
            ],
            'customer_approval_items' => [
                'id', 'approval_id', 'service_item_id', 'item_type_snapshot',
                'item_name_snapshot', 'qty_snapshot', 'description_snapshot',
                'unit_price_snapshot', 'subtotal_snapshot', 'decision',
            ],
            'payments' => [
                'id', 'service_id', 'amount', 'payment_type', 'payment_method',
                'note', 'received_by', 'paid_at', 'created_at',
            ],
            'service_status_history' => [
                'id', 'service_id', 'status', 'note', 'duration_minutes',
                'changed_by', 'created_at',
            ],
            'service_activities' => [
                'id', 'service_id', 'activity_type', 'note', 'duration_minutes',
                'created_by', 'created_at',
            ],
            'service_activity_photos' => [
                'id', 'activity_id', 'stored_name', 'original_name', 'mime_type',
                'size_bytes', 'public_token', 'created_at',
            ],
            'service_reviews' => [
                'id', 'service_id', 'rating', 'resolution', 'admin_service',
                'comment', 'technician_id', 'created_at',
            ],
            'wa_settings' => [
                'id', 'auto_send', 'test_mode', 'test_number', 'linked_phone',
                'updated_by', 'updated_at',
            ],
            'wa_outbox' => [
                'id', 'service_id', 'event_type', 'dedupe_key', 'recipient_phone',
                'recipient_name', 'payload_json', 'status', 'attempts',
                'next_attempt_at', 'last_error', 'sent_to', 'rendered_text',
                'wa_message_id', 'created_by', 'created_at', 'sent_at',
            ],
        ];

        foreach ($expectedTables as $table => $columns) {
            $this->assertTrue(Schema::hasTable($table), "Tabel {$table} tidak ditemukan.");
            $this->assertTrue(
                Schema::hasColumns($table, $columns),
                "Kolom kunci pada tabel {$table} tidak lengkap."
            );
        }
    }

    public function test_out_of_scope_tables_are_not_created(): void
    {
        $this->assertFalse(Schema::hasTable('performance_targets'));
    }
}
