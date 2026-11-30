<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // ONB-002: daftar persyaratan per jenis layanan (null = bawaan). Dinonaktifkan, tidak dihapus.
        Schema::create('onb_requirements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('service_type_id')->nullable()->constrained('service_types');
            $table->string('label', 150);
            $table->string('kind', 20); // manual | contract_signed | account_linked | employee_validated
            $table->boolean('required')->default(true);
            $table->unsignedInteger('position');
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        // WF-ONB: draft | checklist | verified | ready | active | cancelled. Satu proses berjalan per karyawan.
        Schema::create('onb_cases', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_id')->constrained('employees');
            $table->foreignId('application_id')->nullable()->unique()->constrained('car_applications'); // asal kandidat (BR-ONB)
            $table->date('start_date');
            $table->string('status', 10)->default('draft');
            $table->foreignId('pic_user_id')->nullable()->constrained('users');
            $table->string('active_key', 20)->nullable()->unique();
            $table->unsignedBigInteger('verified_by')->nullable();
            $table->timestamp('verified_at')->nullable();
            $table->unsignedBigInteger('activated_by')->nullable();
            $table->timestamp('activated_at')->nullable();
            $table->string('reason', 500)->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->timestamps();
        });

        Schema::create('onb_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('case_id')->constrained('onb_cases');
            $table->string('label', 150);
            $table->string('kind', 20);
            $table->boolean('required');
            $table->string('status', 10)->default('pending'); // pending | done | waived
            $table->date('due_date')->nullable();
            $table->string('note', 500)->nullable();
            $table->unsignedBigInteger('done_by')->nullable();
            $table->timestamp('done_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        foreach (['onb_items', 'onb_cases', 'onb_requirements'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
