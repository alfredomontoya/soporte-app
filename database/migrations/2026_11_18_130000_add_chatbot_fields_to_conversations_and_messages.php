<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('conversations', function (Blueprint $table): void {
            // Opaque bearer token for guests resuming their web chat.
            $table->string('public_token', 64)->nullable()->unique()->after('id');
            // Persistent finite-state data for the deterministic chatbot flow.
            $table->json('bot_state')->nullable()->after('status');
        });

        Schema::table('messages', function (Blueprint $table): void {
            // Options, quick replies and structured summaries rendered by the chat UI.
            $table->json('metadata')->nullable()->after('body');
        });
    }

    public function down(): void
    {
        Schema::table('messages', function (Blueprint $table): void {
            $table->dropColumn('metadata');
        });

        Schema::table('conversations', function (Blueprint $table): void {
            $table->dropUnique(['public_token']);
            $table->dropColumn(['public_token', 'bot_state']);
        });
    }
};
