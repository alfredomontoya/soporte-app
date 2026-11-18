<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('conversations', function (Blueprint $table): void {
            // WhatsApp wa_id or Messenger PSID. It identifies the external contact
            // without exposing platform-specific identity tables to the chatbot.
            $table->string('external_contact_id')->nullable()->after('channel_id');

            $table->index(['channel_id', 'external_contact_id'], 'conversations_external_contact_index');
        });
    }

    public function down(): void
    {
        Schema::table('conversations', function (Blueprint $table): void {
            $table->dropIndex('conversations_external_contact_index');
            $table->dropColumn('external_contact_id');
        });
    }
};
