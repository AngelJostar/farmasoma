<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('username', 160)->nullable()->unique();
            $table->string('role', 30)->default('viewer');
            $table->boolean('active')->default(true);
            $table->string('source_key')->nullable()->unique();
        });
        Schema::create('companies', function (Blueprint $table) {
            $table->id();
            $table->string('source_key')->nullable()->unique();
            $table->string('name', 200)->unique();
            foreach (['slug', 'industry', 'legal_name', 'contact_name', 'contact_email', 'contact_phone', 'email', 'phone', 'website', 'address', 'color', 'logo_url'] as $field) {
                $table->string($field)->nullable();
            }
            $table->text('notes')->nullable();
            $table->string('status', 30)->default('active')->index();
            $table->boolean('is_favorite')->default(false);
            $table->json('channels')->nullable();
            $table->timestamps();
        });
        Schema::create('campaigns', function (Blueprint $table) {
            $table->id();
            $table->string('source_key')->nullable()->unique();
            $table->foreignId('company_id')->constrained()->restrictOnDelete();
            $table->string('name', 200);
            $table->string('channel', 30)->nullable();
            $table->json('channels')->nullable();
            $table->json('social_networks')->nullable();
            $table->json('meta_ad_ids')->nullable();
            $table->string('source')->nullable();
            $table->string('status', 30)->default('draft')->index();
            $table->text('objective')->nullable();
            $table->date('start_date')->nullable();
            $table->date('end_date')->nullable();
            $table->decimal('budget', 14, 2)->default(0);
            $table->text('description')->nullable();
            $table->json('tags')->nullable();
            $table->timestamps();
        });
        Schema::create('leads', function (Blueprint $table) {
            $table->id();
            $table->string('source_key')->nullable()->unique();
            $table->foreignId('company_id')->constrained()->restrictOnDelete();
            $table->foreignId('campaign_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('assigned_to')->nullable()->constrained('users')->nullOnDelete();
            $table->string('name', 200);
            $table->string('phone', 80)->nullable()->index();
            $table->string('email')->nullable();
            $table->string('wa_id', 80)->nullable();
            $table->string('provider', 40)->nullable();
            $table->string('source')->nullable();
            $table->string('status', 30)->default('nuevo')->index();
            $table->text('notes')->nullable();
            $table->decimal('value', 14, 2)->default(0);
            $table->json('tags')->nullable();
            $table->json('referral')->nullable();
            $table->string('attribution', 40)->nullable();
            $table->timestamps();
        });
        Schema::create('conversations', function (Blueprint $table) {
            $table->id();
            $table->string('source_key')->nullable()->unique();
            $table->foreignId('company_id')->constrained()->restrictOnDelete();
            $table->foreignId('lead_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('campaign_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('assigned_to')->nullable()->constrained('users')->nullOnDelete();
            $table->string('contact_name')->nullable();
            $table->string('wa_id', 80)->nullable();
            $table->string('phone_number_id', 80)->nullable();
            $table->string('channel', 40)->default('whatsapp');
            $table->string('source')->nullable();
            $table->string('status', 30)->default('open');
            $table->text('last_message')->nullable();
            $table->timestamp('last_message_at')->nullable()->index();
            $table->unsignedInteger('unread_count')->default(0);
            $table->text('notes')->nullable();
            $table->json('referral')->nullable();
            $table->string('attribution', 40)->nullable();
            $table->timestamps();
            $table->unique(['company_id', 'phone_number_id', 'wa_id'], 'conversation_receiver_contact');
        });
        Schema::create('messages', function (Blueprint $table) {
            $table->id();
            $table->string('source_key')->nullable()->unique();
            $table->foreignId('conversation_id')->constrained()->cascadeOnDelete();
            $table->foreignId('campaign_id')->nullable()->constrained()->nullOnDelete();
            $table->string('provider_id', 255)->nullable()->unique();
            $table->string('direction', 15)->default('in');
            $table->string('type', 40)->default('text');
            $table->text('body')->nullable();
            $table->json('metadata')->nullable();
            $table->json('referral')->nullable();
            $table->string('attribution', 40)->nullable();
            $table->timestamp('sent_at')->nullable()->index();
            $table->timestamp('received_at')->nullable();
            $table->timestamps();
        });
        Schema::create('activities', function (Blueprint $table) {
            $table->id();
            $table->string('source_key')->nullable()->unique();
            $table->foreignId('company_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('campaign_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('type', 80);
            $table->text('description');
            $table->json('metadata')->nullable();
            $table->timestamps();
        });
        Schema::create('workspace_settings', function (Blueprint $table) {
            $table->string('key')->primary();
            $table->json('value')->nullable();
        });
        Schema::create('whatsapp_receipts', function (Blueprint $table) {
            $table->string('message_id', 255)->primary();
            $table->timestamp('received_at');
        });
    }

    public function down(): void
    {
        foreach (['whatsapp_receipts', 'workspace_settings', 'activities', 'messages', 'conversations', 'leads', 'campaigns', 'companies'] as $table) {
            Schema::dropIfExists($table);
        }
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn(['username', 'role', 'active', 'source_key']));
    }
};
