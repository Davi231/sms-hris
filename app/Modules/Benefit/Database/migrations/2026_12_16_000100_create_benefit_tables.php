<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // BEN-002: program dan parameternya berversi. TODO-DEC-04: tidak ada tarif bawaan.
        Schema::create('ben_programs', function (Blueprint $table) {
            $table->id();
            $table->string('code', 30)->unique();
            $table->string('name', 120);
            $table->string('status', 10)->default('active');
            $table->timestamps();
        });

        Schema::create('ben_program_versions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('program_id')->constrained('ben_programs');
            $table->unsignedInteger('version');
            $table->date('effective_from');
            $table->string('basis', 10); // basic | gross
            $table->decimal('employee_percent', 7, 4)->default(0);
            $table->decimal('employee_fixed', 15, 2)->default(0);
            $table->decimal('employer_percent', 7, 4)->default(0); // BR-BEN: terpisah; tidak mengurangi take-home pay
            $table->decimal('employer_fixed', 15, 2)->default(0);
            $table->decimal('basis_cap', 15, 2)->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->timestamps();

            $table->unique(['program_id', 'version']);
        });

        // BEN-001/004: kepesertaan bertanggal efektif; perubahan menutup baris lama.
        Schema::create('ben_enrollments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_id')->constrained('employees');
            $table->foreignId('program_id')->constrained('ben_programs');
            $table->string('member_number', 50)->nullable();
            $table->string('status', 10); // active | inactive
            $table->date('effective_from');
            $table->date('effective_to')->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->timestamps();

            $table->index(['employee_id', 'program_id', 'effective_from']);
        });
    }

    public function down(): void
    {
        foreach (['ben_enrollments', 'ben_program_versions', 'ben_programs'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
