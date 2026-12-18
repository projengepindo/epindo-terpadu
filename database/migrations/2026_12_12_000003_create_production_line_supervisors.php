<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('production_line_supervisors')) {
            Schema::create('production_line_supervisors', function (Blueprint $table) {
                $table->id();
                $table->string('line', 20)->unique();
                $table->string('supervisor_name', 120);
                $table->unsignedBigInteger('supervisor_user_id')->nullable();
                $table->string('supervisor_email', 120)->nullable();
                $table->string('supervisor_nik', 20)->nullable();
                $table->boolean('is_active')->default(true);
                $table->text('notes')->nullable();
                $table->timestamps();

                $table->foreign('supervisor_user_id')->references('id')->on('users')->nullOnDelete();
                $table->index(['line', 'is_active']);
            });
        }

        // Default mapping dari data users & loading_shifts
        $defaults = [
            ['line' => 'PZ6', 'supervisor_name' => 'AHMAD SARIPUDIN', 'supervisor_email' => 'emp250@epindo.local', 'supervisor_nik' => '250'],
            ['line' => 'PZIR', 'supervisor_name' => 'ENT. A', 'supervisor_email' => 'enta.pzir@epindo.co.id', 'supervisor_nik' => null],
            ['line' => 'PN1', 'supervisor_name' => 'BPK. HENDRA', 'supervisor_email' => 'hendra.spv@epindo.co.id', 'supervisor_nik' => null],
            ['line' => 'PBR', 'supervisor_name' => 'BPK. RUDI', 'supervisor_email' => 'rudi.pz6@epindo.co.id', 'supervisor_nik' => null],
            ['line' => 'PHC', 'supervisor_name' => 'BPK. DEDI', 'supervisor_email' => 'dedi.phc@epindo.co.id', 'supervisor_nik' => null],
            ['line' => 'PEN', 'supervisor_name' => 'BPK. SURYO', 'supervisor_email' => null, 'supervisor_nik' => null],
        ];

        foreach ($defaults as $d) {
            $userId = null;
            if (! empty($d['supervisor_email'])) {
                $userId = DB::table('users')->where('email', $d['supervisor_email'])->value('id');
            }
            DB::table('production_line_supervisors')->updateOrInsert(
                ['line' => $d['line']],
                array_merge($d, ['supervisor_user_id' => $userId, 'is_active' => true])
            );
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('production_line_supervisors');
    }
};
