<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Urutan nomor employee (satu baris, dikunci saat dipakai) agar nomor unik walau dibuat bersamaan.
        Schema::create('employee_counters', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('last_number')->default(0);
        });

        // Satu baris = satu orang SEUMUR HIDUP (satu ID employee). NIK terenkripsi + hash buta untuk cek duplikat.
        Schema::create('employees', function (Blueprint $table) {
            $table->id();
            $table->string('employee_number', 30)->unique();
            $table->unsignedBigInteger('user_id')->nullable()->unique();       // akun yang ditautkan (identitas dari AUTH)
            $table->string('full_name', 150);
            $table->text('nik_enc')->nullable();
            $table->char('nik_hash', 64)->nullable()->unique();
            $table->string('nik_masked', 24)->nullable();
            $table->date('birth_date')->nullable();
            $table->string('birth_place', 100)->nullable();
            $table->string('gender', 10)->nullable();
            $table->string('phone', 30)->nullable();
            $table->string('personal_email', 190)->nullable();
            $table->text('address')->nullable();
            $table->string('emergency_name', 150)->nullable();
            $table->string('emergency_phone', 30)->nullable();
            $table->string('emergency_relation', 60)->nullable();
            $table->date('join_date')->nullable();
            $table->string('status', 12)->default('draft');                     // draft | validated | active | inactive (tidak dihapus)
            $table->timestamp('activated_at')->nullable();
            $table->timestamp('deactivated_at')->nullable();
            $table->string('deactivation_reason', 500)->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->timestamps();

            $table->index('status');
            $table->index('full_name');
        });

        // Hubungan kerja internal bertanggal efektif: unit + jabatan (ORG). Site/proyek adalah penempatan (ASN).
        Schema::create('employee_employments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_id')->constrained('employees');
            $table->unsignedInteger('version');
            $table->unsignedBigInteger('unit_id');
            $table->unsignedBigInteger('position_id');
            $table->date('effective_from');
            $table->string('reason', 500)->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->timestamps();

            $table->unique(['employee_id', 'version']);
            $table->index(['unit_id', 'effective_from']);
            $table->index('position_id');
        });

        // Rekening: SATU-SATUNYA jalur masuk adalah perubahan yang disetujui; payroll hanya membaca baris ini (yang pending tidak ada di sini).
        Schema::create('employee_bank_accounts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_id')->constrained('employees');
            $table->unsignedInteger('version');
            $table->string('bank_name', 100);
            $table->text('account_number_enc');
            $table->string('account_masked', 24);
            $table->string('account_holder', 150);
            $table->date('effective_from');
            $table->unsignedBigInteger('change_id')->nullable();
            $table->unsignedBigInteger('approved_by')->nullable();
            $table->timestamps();

            $table->unique(['employee_id', 'version']);
            $table->index(['employee_id', 'effective_from']);
        });

        // Histori dan permintaan perubahan profil (EMP-004). kind: identity | bank | profile (langsung, status applied).
        Schema::create('employee_changes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_id')->constrained('employees');
            $table->string('kind', 12);
            $table->string('status', 12)->default('draft');                     // draft | in_review | returned | approved | rejected | cancelled | applied
            $table->text('payload_enc')->nullable();                            // nilai baru (terenkripsi; bisa memuat NIK/rekening)
            $table->json('fields');                                             // nama field yang diubah
            $table->json('summary')->nullable();                                // sebelum/sesudah yang aman ditampilkan (sudah dimasking)
            $table->string('reason', 500)->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->unsignedBigInteger('last_edited_by')->nullable();
            $table->unsignedBigInteger('approved_by')->nullable();
            $table->timestamp('approved_at')->nullable();
            $table->timestamps();

            $table->index(['employee_id', 'status']);
        });
    }

    public function down(): void
    {
        foreach (['employee_changes', 'employee_bank_accounts', 'employee_employments', 'employees', 'employee_counters'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
