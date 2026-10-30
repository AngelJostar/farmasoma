<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('campaign_resources', function (Blueprint $table) {
            $table->id();
            $table->foreignId('campaign_id')->constrained()->restrictOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->uuid('request_id');
            $table->unique(['campaign_id', 'request_id']);
            $table->string('name', 100);
            $table->text('description')->nullable();
            $table->boolean('enabled')->default(true);
            $table->string('original_name', 200);
            $table->string('mime_type', 100);
            $table->unsignedBigInteger('size');
            $table->string('path')->unique();
            $table->string('checksum', 64);
            $table->timestamps();
            $table->softDeletes();
            $table->index(['campaign_id', 'deleted_at', 'enabled']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('campaign_resources');
    }
};
