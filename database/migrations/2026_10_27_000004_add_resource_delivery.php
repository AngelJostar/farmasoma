<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('campaign_resources', function (Blueprint $table) {
            $table->boolean('auto_send')->default(false);
            $table->text('send_condition')->nullable();
        });
        Schema::table('ai_reply_drafts', function (Blueprint $table) {
            $table->json('attachment')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('ai_reply_drafts', fn (Blueprint $table) => $table->dropColumn('attachment'));
        Schema::table('campaign_resources', fn (Blueprint $table) => $table->dropColumn(['auto_send', 'send_condition']));
    }
};