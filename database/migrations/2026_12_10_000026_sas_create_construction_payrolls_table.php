<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('construction_payrolls', function (Blueprint $table) {
            $table->id();
            $table->foreignId('construction_project_id')->constrained('construction_projects')->cascadeOnDelete();
            $table->string('code')->unique();
            $table->string('contractor');
            $table->string('description');
            $table->string('area')->nullable();
            $table->string('periodicity');
            $table->date('period_start');
            $table->date('period_end');
            $table->decimal('progress', 5, 2)->default(0);
            $table->decimal('amount', 15, 2)->default(0);
            $table->string('status')->default('En revision')->index();
            $table->date('payment_date')->nullable();
            $table->timestamps();
        });

    }

    public function down(): void
    {
        Schema::dropIfExists('construction_payrolls');
    }
};
