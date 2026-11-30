<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Master shift (SHF-001). site_id null = berlaku untuk semua site. Dinonaktifkan, tidak dihapus.
        Schema::create('shift_templates', function (Blueprint $table) {
            $table->id();
            $table->string('code', 30)->unique();
            $table->string('name', 100);
            $table->foreignId('site_id')->nullable()->constrained('sites');
            $table->string('status', 10)->default('active');
            $table->unsignedBigInteger('created_by')->nullable();
            $table->unsignedBigInteger('last_edited_by')->nullable();
            $table->timestamp('deactivated_at')->nullable();
            $table->string('deactivation_reason', 500)->nullable();
            $table->timestamps();
        });

        // Jam berversi bertanggal efektif (BR-02). Jam lokal "HH:MM"; selesai <= mulai berarti melewati tengah malam.
        Schema::create('shift_template_versions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('template_id')->constrained('shift_templates');
            $table->unsignedInteger('version');
            $table->string('start_time', 5);
            $table->string('end_time', 5);
            $table->string('break_start', 5)->nullable();
            $table->unsignedSmallInteger('break_minutes')->default(0);
            $table->date('effective_from');
            $table->string('reason', 500)->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->timestamps();

            $table->unique(['template_id', 'version']);
            $table->index(['template_id', 'effective_from']);
        });

        // Pola rotasi (SHF-005): siklus N hari; hari tanpa template = libur.
        Schema::create('shift_patterns', function (Blueprint $table) {
            $table->id();
            $table->string('code', 30)->unique();
            $table->string('name', 100);
            $table->foreignId('site_id')->nullable()->constrained('sites');
            $table->string('status', 10)->default('active');
            $table->unsignedBigInteger('created_by')->nullable();
            $table->unsignedBigInteger('last_edited_by')->nullable();
            $table->timestamp('deactivated_at')->nullable();
            $table->string('deactivation_reason', 500)->nullable();
            $table->timestamps();
        });

        Schema::create('shift_pattern_days', function (Blueprint $table) {
            $table->id();
            $table->foreignId('pattern_id')->constrained('shift_patterns');
            $table->unsignedSmallInteger('position');
            $table->foreignId('template_id')->nullable()->constrained('shift_templates');

            $table->unique(['pattern_id', 'position']);
        });

        // Tanggal pengecualian (libur). site_id null = semua site. Dinonaktifkan, tidak dihapus.
        Schema::create('shift_calendar_exceptions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('site_id')->nullable()->constrained('sites');
            $table->date('date');
            $table->string('name', 150);
            $table->string('status', 10)->default('active');
            $table->unsignedBigInteger('created_by')->nullable();
            $table->unsignedBigInteger('last_edited_by')->nullable();
            $table->timestamp('deactivated_at')->nullable();
            $table->string('deactivation_reason', 500)->nullable();
            $table->timestamps();

            $table->index(['date', 'status']);
        });

        // Koreksi tanggal lewat (EX-SHF): satu permintaan per proyek + site. Status: draft | in_review | approved | rejected | returned | cancelled.
        Schema::create('shift_corrections', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained('projects');
            $table->foreignId('site_id')->constrained('sites');
            $table->date('from_date');
            $table->date('to_date');
            $table->string('reason', 500);
            $table->string('status', 12)->default('draft');
            $table->unsignedInteger('version')->default(1);
            $table->unsignedBigInteger('created_by')->nullable();
            $table->unsignedBigInteger('last_edited_by')->nullable();
            $table->unsignedBigInteger('approved_by')->nullable();
            $table->timestamp('approved_at')->nullable();
            $table->timestamps();
        });

        Schema::create('shift_publications', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('actor_id')->nullable();
            $table->date('from_date');
            $table->date('to_date');
            $table->unsignedInteger('entry_count');
            $table->foreignId('correction_id')->nullable()->constrained('shift_corrections');
            $table->timestamp('published_at');
            $table->timestamps();
        });

        // Jadwal per karyawan per tanggal kerja lokal site. Versi: draft | in_review -> published -> superseded; draft -> discarded.
        // open_key/live_key (unik, NULL bila tidak berlaku) menjamin paling banyak satu draf dan satu versi terbit per karyawan per tanggal.
        Schema::create('shift_entries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_id')->constrained('employees');
            $table->foreignId('assignment_id')->constrained('assignments');
            $table->foreignId('project_id')->constrained('projects');
            $table->foreignId('site_id')->constrained('sites');
            $table->date('work_date');
            $table->string('kind', 5);                                  // shift | off | none (penarikan)
            $table->foreignId('template_version_id')->nullable()->constrained('shift_template_versions');
            $table->string('shift_code', 30)->nullable();               // salinan kode saat dijadwalkan
            $table->string('timezone', 40);
            $table->dateTime('starts_at')->nullable();                  // UTC
            $table->dateTime('ends_at')->nullable();
            $table->dateTime('break_starts_at')->nullable();
            $table->unsignedSmallInteger('break_minutes')->default(0);
            $table->string('source', 10);                               // individual | import | bulk | pattern
            $table->string('state', 10)->default('draft');
            $table->unsignedInteger('revision')->default(1);
            $table->string('note', 500)->nullable();
            $table->string('open_key', 40)->nullable()->unique();
            $table->string('live_key', 40)->nullable()->unique();
            $table->foreignId('publication_id')->nullable()->constrained('shift_publications');
            $table->foreignId('correction_id')->nullable()->constrained('shift_corrections');
            $table->unsignedBigInteger('created_by')->nullable();
            $table->unsignedBigInteger('last_edited_by')->nullable();
            $table->unsignedBigInteger('published_by')->nullable();
            $table->timestamp('published_at')->nullable();
            $table->timestamp('superseded_at')->nullable();
            $table->timestamps();

            $table->index(['employee_id', 'work_date']);
            $table->index(['site_id', 'work_date', 'state']);
            $table->index(['assignment_id', 'state']);
        });
    }

    public function down(): void
    {
        foreach (['shift_entries', 'shift_publications', 'shift_corrections', 'shift_calendar_exceptions', 'shift_pattern_days', 'shift_patterns', 'shift_template_versions', 'shift_templates'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
