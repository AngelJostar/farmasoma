<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('occasional_service_payments', function (Blueprint $table) {
            $table->date('payment_paid_on')->nullable()->index();
            $table->string('payment_file_path')->nullable();
            $table->string('payment_original_name')->nullable();
            $table->foreignId('paid_by')->nullable()->constrained('users')->nullOnDelete();
        });

    }

    public function down(): void
    {
        Schema::table('occasional_service_payments', function (Blueprint $table) {
            $table->dropConstrainedForeignId('paid_by');
            $table->dropColumn(['payment_paid_on', 'payment_file_path', 'payment_original_name']);
        });

    }
};
