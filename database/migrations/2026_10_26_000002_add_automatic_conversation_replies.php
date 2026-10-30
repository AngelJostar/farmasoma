<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('conversations', function (Blueprint $table) {
            $table->string('ai_mode', 20)->default('supervised');
            $table->foreignId('ai_activated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->unsignedBigInteger('ai_after_message_id')->default(0);
            $table->timestamp('ai_mode_changed_at')->nullable();
        });
        DB::table('conversations')->where('ai_paused', true)->update(['ai_mode' => 'off']);
        Schema::create('automatic_reply_runs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('conversation_id')->constrained()->cascadeOnDelete();
            $table->foreignId('source_message_id')->unique()->constrained('messages')->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->unsignedBigInteger('revision');
            $table->unsignedBigInteger('assigned_to')->nullable();
            $table->string('settings_hash', 64);
            $table->uuid('request_id')->unique();
            $table->string('status', 20)->default('queued')->index();
            $table->foreignId('draft_id')->nullable()->constrained('ai_reply_drafts')->nullOnDelete();
            $table->foreignId('message_id')->nullable()->constrained('messages')->nullOnDelete();
            $table->string('failure_code', 80)->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('automatic_reply_runs');
        Schema::table('conversations', function (Blueprint $table) {
            $table->dropConstrainedForeignId('ai_activated_by');
            $table->dropColumn(['ai_mode', 'ai_after_message_id', 'ai_mode_changed_at']);
        });
    }
};
