<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ai_reply_drafts', function (Blueprint $table) {
            $table->json('interactive')->nullable();
            $table->json('agent_snapshot')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('ai_reply_drafts', fn (Blueprint $table) => $table->dropColumn(['interactive', 'agent_snapshot']));
    }
};
