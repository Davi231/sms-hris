<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Kebijakan absensi per site, berversi dan bertanggal efektif. Kini hanya selfie (TODO-DEC-02); bawaan tanpa baris = tidak wajib.
        Schema::create('attendance_policies', function (Blueprint $table) {
            $table->id();
            $table->foreignId('site_id')->constrained('sites');
            $table->unsignedInteger('version');
            $table->boolean('selfie_required');
            $table->date('effective_from');
            $table->string('reason', 500);
            $table->unsignedBigInteger('created_by')->nullable();
            $table->timestamps();

            $table->unique(['site_id', 'version']);
        });

        // Satu catatan per karyawan per tanggal kerja, terikat pada versi jadwal terbit saat kejadian. State: open | complete | validated | rejected.
        Schema::create('attendance_records', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_id')->constrained('employees');
            $table->foreignId('assignment_id')->constrained('assignments');
            $table->foreignId('project_id')->constrained('projects');
            $table->foreignId('site_id')->constrained('sites');
            $table->date('work_date');
            $table->foreignId('shift_entry_id')->constrained('shift_entries');
            $table->string('shift_code', 30)->nullable();
            $table->string('timezone', 40);
            $table->dateTime('scheduled_start');                       // UTC, salinan dari jadwal
            $table->dateTime('scheduled_end');
            $table->unsignedSmallInteger('break_minutes')->default(0);
            $table->dateTime('clock_in_at')->nullable();               // waktu server, UTC
            $table->dateTime('clock_out_at')->nullable();
            $table->string('state', 10)->default('open');
            $table->json('exceptions');
            $table->boolean('needs_review')->default(false);
            $table->string('source', 10)->default('self');             // self | correction | import
            $table->unsignedBigInteger('reviewed_by')->nullable();
            $table->timestamp('reviewed_at')->nullable();
            $table->string('review_note', 500)->nullable();
            $table->timestamps();

            $table->unique(['employee_id', 'work_date']);
            $table->index(['site_id', 'work_date']);
            $table->index(['state', 'needs_review']);
        });

        // Koreksi (ATT-003): perubahan berlaku hanya setelah disetujui. Status: draft | in_review | approved | rejected | returned | cancelled.
        Schema::create('attendance_corrections', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_id')->constrained('employees');
            $table->foreignId('assignment_id')->constrained('assignments');
            $table->foreignId('project_id')->constrained('projects');
            $table->foreignId('site_id')->constrained('sites');
            $table->date('work_date');
            $table->string('timezone', 40);
            $table->dateTime('requested_in_at')->nullable();
            $table->dateTime('requested_out_at')->nullable();
            $table->string('reason', 500);
            $table->string('evidence_path', 200)->nullable();
            $table->string('evidence_mime', 60)->nullable();
            $table->string('evidence_sha256', 64)->nullable();
            $table->string('status', 12)->default('draft');
            $table->unsignedInteger('version')->default(1);
            $table->foreignId('record_id')->nullable()->constrained('attendance_records');
            $table->unsignedBigInteger('created_by')->nullable();
            $table->unsignedBigInteger('last_edited_by')->nullable();
            $table->unsignedBigInteger('approved_by')->nullable();
            $table->timestamp('approved_at')->nullable();
            $table->timestamps();

            $table->index(['employee_id', 'work_date']);
            $table->index(['site_id', 'status']);
        });

        // Bukti tiap kejadian, append-only. Lokasi hanya direkam di sini, saat absensi (aturan 10).
        Schema::create('attendance_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('record_id')->constrained('attendance_records');
            $table->string('type', 3);                                 // in | out
            $table->dateTime('occurred_at');
            $table->decimal('latitude', 10, 7)->nullable();
            $table->decimal('longitude', 10, 7)->nullable();
            $table->unsignedInteger('accuracy_m')->nullable();
            $table->unsignedInteger('distance_m')->nullable();
            $table->foreignId('geofence_id')->nullable()->constrained('site_geofences');
            $table->unsignedInteger('radius_m')->nullable();
            $table->string('location_result', 10)->nullable();         // inside | outside | mobile
            $table->string('photo_path', 200)->nullable();
            $table->string('photo_sha256', 64)->nullable();
            $table->string('source', 10);
            $table->foreignId('correction_id')->nullable()->constrained('attendance_corrections');
            $table->unsignedBigInteger('actor_id')->nullable();
            $table->timestamp('created_at')->nullable();

            $table->index(['record_id', 'type']);
        });
    }

    public function down(): void
    {
        foreach (['attendance_events', 'attendance_corrections', 'attendance_records', 'attendance_policies'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
