<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('messages', function (Blueprint $table): void {
            $table->index(['conversation_id', 'sender_type', 'is_read'], 'messages_conversation_sender_read_index');
        });

        Schema::table('service_visits', function (Blueprint $table): void {
            $table->index(['technician_id', 'scheduled_at'], 'service_visits_technician_scheduled_index');
        });

        Schema::table('backup_records', function (Blueprint $table): void {
            $table->index(['status', 'finished_at'], 'backup_records_status_finished_index');
        });
    }

    public function down(): void
    {
        Schema::table('backup_records', function (Blueprint $table): void {
            $table->dropIndex('backup_records_status_finished_index');
        });

        Schema::table('service_visits', function (Blueprint $table): void {
            $table->dropIndex('service_visits_technician_scheduled_index');
        });

        Schema::table('messages', function (Blueprint $table): void {
            $table->dropIndex('messages_conversation_sender_read_index');
        });
    }
};
