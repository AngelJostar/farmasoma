<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('facebook_connections', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->unique()->constrained()->restrictOnDelete();
            $table->string('page_id', 40);
            $table->string('page_name', 255);
            $table->text('page_access_token');
            $table->string('status', 30)->default('connected');
            $table->timestamp('verified_at')->nullable();
            $table->string('last_error', 500)->nullable();
            $table->timestamps();
        });

        Schema::create('facebook_publications', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->restrictOnDelete();
            $table->foreignId('facebook_connection_id')->constrained()->restrictOnDelete();
            $table->string('page_id', 40);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('published_by')->nullable()->constrained('users')->nullOnDelete();
            $table->text('message');
            $table->text('link')->nullable();
            $table->string('status', 30)->default('draft');
            $table->string('provider_post_id', 100)->nullable()->unique();
            $table->timestamp('published_at')->nullable();
            $table->string('last_error', 500)->nullable();
            $table->timestamps();
            $table->index(['company_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('facebook_publications');
        Schema::dropIfExists('facebook_connections');
    }
};
