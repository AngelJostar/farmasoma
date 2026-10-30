<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('campaigns', function (Blueprint $table) {
            $table->json('ai_settings')->nullable();
        });
        Schema::table('conversations', function (Blueprint $table) {
            $table->timestamp('marketing_opted_out_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('campaigns', function (Blueprint $table) {
            $table->dropColumn('ai_settings');
        });
        Schema::table('conversations', function (Blueprint $table) {
            $table->dropColumn('marketing_opted_out_at');
        });
    }
};