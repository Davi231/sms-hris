<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // TAX-001: profil berversi; nomor pajak terenkripsi + masking.
        Schema::create('tax_profiles', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_id')->constrained('employees');
            $table->unsignedInteger('version');
            $table->string('tax_status', 20);
            $table->text('tax_number_enc')->nullable();
            $table->string('tax_number_masked', 40)->nullable();
            $table->date('effective_from');
            $table->unsignedBigInteger('created_by')->nullable();
            $table->timestamps();

            $table->unique(['employee_id', 'version']);
        });

        // TAX-002: versi aturan bertanggal efektif. TODO-DEC-04: tidak ada tarif legal bawaan. method: manual | flat_percent. Status: draft | active.
        Schema::create('tax_rules', function (Blueprint $table) {
            $table->id();
            $table->unsignedInteger('version')->unique();
            $table->string('method', 20);
            $table->decimal('percent', 7, 4)->nullable();
            $table->string('note', 500);
            $table->date('effective_from');
            $table->string('status', 10)->default('draft');
            $table->unsignedBigInteger('created_by')->nullable();
            $table->unsignedBigInteger('activated_by')->nullable();
            $table->timestamps();
        });

        // TAX-003: hasil per periode payroll. Status: missing | calculated | reviewed. Jumlah terenkripsi.
        Schema::create('tax_results', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('period_id');
            $table->foreignId('employee_id')->constrained('employees');
            $table->foreignId('rule_id')->nullable()->constrained('tax_rules');
            $table->unsignedInteger('profile_version')->nullable();
            $table->text('base')->nullable();
            $table->text('amount')->nullable();
            $table->string('status', 10);
            $table->string('issue', 30)->nullable();
            $table->string('reason', 500)->nullable();
            $table->unsignedBigInteger('calculated_by')->nullable();
            $table->unsignedBigInteger('reviewed_by')->nullable();
            $table->timestamp('reviewed_at')->nullable();
            $table->timestamps();

            $table->unique(['period_id', 'employee_id']);
        });
    }

    public function down(): void
    {
        foreach (['tax_results', 'tax_rules', 'tax_profiles'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
