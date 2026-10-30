<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('instagram_connections', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->unique()->constrained()->restrictOnDelete();
            $table->foreignId('facebook_connection_id')->constrained()->restrictOnDelete();
            $table->string('page_id', 40);
            $table->string('instagram_user_id', 40);
            $table->string('username', 30);
            $table->string('name', 255)->nullable();
            $table->text('page_access_token');
            $table->string('status', 30)->default('connected');
            $table->timestamp('verified_at')->nullable();
            $table->string('last_error', 500)->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('instagram_connections');
    }
};
