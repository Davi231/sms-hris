<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Laporan kerja (WF-WRK). Status: draft | in_review | returned | approved | rejected. Tidak dihapus.
        // active_key menjaga satu laporan per karyawan, template, dan tanggal kerja (EX-WRK); dilepas bila ditolak.
        Schema::create('work_reports', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_id')->constrained('employees');
            $table->foreignId('assignment_id')->constrained('assignments');
            $table->foreignId('project_id')->constrained('projects');
            $table->foreignId('site_id')->constrained('sites');
            $table->foreignId('template_id')->constrained('form_templates');
            $table->foreignId('template_version_id')->constrained('form_template_versions'); // laporan mengikuti versi saat dibuat
            $table->date('work_date');
            $table->string('status', 10)->default('draft');
            $table->unsignedInteger('revision')->default(1);
            $table->string('active_key', 60)->nullable()->unique();
            $table->timestamp('submitted_at')->nullable();
            $table->unsignedBigInteger('decided_by')->nullable();
            $table->timestamp('decided_at')->nullable();
            $table->string('decision_note', 500)->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->unsignedBigInteger('last_edited_by')->nullable();
            $table->timestamps();

            $table->index(['employee_id', 'work_date']);
            $table->index(['site_id', 'work_date']);
        });

        // Satu baris per revisi: isi revisi yang sudah dikirim tidak diubah (E2E-03).
        Schema::create('work_report_versions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('report_id')->constrained('work_reports');
            $table->unsignedInteger('revision');
            $table->json('answers');
            $table->string('status', 10)->default('draft'); // draft | submitted | returned | approved | rejected
            $table->timestamp('submitted_at')->nullable();
            $table->unsignedBigInteger('decided_by')->nullable();
            $table->timestamp('decided_at')->nullable();
            $table->string('decision_note', 500)->nullable();
            $table->timestamps();

            $table->unique(['report_id', 'revision']);
        });

        Schema::create('work_report_photos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('version_id')->constrained('work_report_versions');
            $table->string('field_key', 40);
            $table->string('path', 200);
            $table->string('mime', 60);
            $table->string('sha256', 64);
            $table->unsignedBigInteger('uploaded_by')->nullable();
            $table->timestamps();

            $table->unique(['version_id', 'field_key', 'sha256']); // unggah ulang tidak menggandakan (UX-03)
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('work_report_photos');
        Schema::dropIfExists('work_report_versions');
        Schema::dropIfExists('work_reports');
    }
};
