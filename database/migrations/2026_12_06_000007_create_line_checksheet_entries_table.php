<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('line_checksheet_entries', function (Blueprint $table) {
            $table->id();
            $table->string('line', 12)->index();
            $table->date('check_date')->index();
            $table->string('shift', 20)->default('Shift 1');
            $table->string('category', 30); // Temperature, pH, Ampere, Chemical, Jig
            $table->string('process_name', 120);
            $table->string('parameter_name', 120);
            $table->decimal('std_min', 10, 2)->nullable();
            $table->decimal('std_max', 10, 2)->nullable();
            $table->decimal('actual_value', 10, 2)->nullable();
            $table->string('unit', 25)->nullable();
            $table->string('status', 15)->default('OK'); // OK / OOS
            $table->string('inspector_name', 100)->nullable();
            $table->string('attachment_path')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('line_checksheet_entries');
    }
};
