<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('wa_settings', function (Blueprint $table): void {
            $table->unsignedBigInteger('id')->primary();
            $table->boolean('auto_send')->default(false);
            $table->boolean('test_mode')->default(true);
            $table->string('test_number', 30)->nullable();
            $table->string('linked_phone', 30)->nullable();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('updated_at')->useCurrent();
        });

        if (in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
            DB::statement(<<<'SQL'
                ALTER TABLE wa_settings
                ADD CONSTRAINT chk_wa_settings_singleton CHECK (id = 1)
            SQL);
        }

        DB::table('wa_settings')->insert([
            'id' => 1,
            'auto_send' => false,
            'test_mode' => true,
            'test_number' => null,
            'linked_phone' => null,
            'updated_by' => null,
            'updated_at' => now(),
        ]);
    }

    public function down(): void
    {
        Schema::dropIfExists('wa_settings');
    }
};
