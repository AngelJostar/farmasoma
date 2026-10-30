<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('companies', fn (Blueprint $table) => $table->json('ai_settings')->nullable());
        Schema::table('conversations', function (Blueprint $table) {
            $table->boolean('ai_paused')->default(false);
            $table->unsignedBigInteger('ai_revision')->default(0);
        });
        Schema::table('messages', function (Blueprint $table) {
            $table->uuid('request_id')->nullable()->unique();
            $table->string('delivery_status', 20)->nullable()->index();
            $table->string('author_type', 20)->nullable();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('failure_code', 80)->nullable();
        });
        Schema::create('ai_reply_drafts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('conversation_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('source_message_id')->nullable()->constrained('messages')->nullOnDelete();
            $table->text('body');
            $table->string('model', 100);
            $table->timestamp('used_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ai_reply_drafts');
        Schema::table('messages', function (Blueprint $table) {
            $table->dropConstrainedForeignId('user_id');
            $table->dropUnique(['request_id']);
            $table->dropIndex(['delivery_status']);
            $table->dropColumn(['request_id', 'delivery_status', 'author_type', 'failure_code']);
        });
        Schema::table('conversations', fn (Blueprint $table) => $table->dropColumn(['ai_paused', 'ai_revision']));
        Schema::table('companies', fn (Blueprint $table) => $table->dropColumn('ai_settings'));
    }
};
