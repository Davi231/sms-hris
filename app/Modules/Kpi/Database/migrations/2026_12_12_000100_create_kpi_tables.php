<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Master template indikator: tidak dihapus; dipensiunkan. Status: draft (belum pernah aktif) | active | retired.
        Schema::create('kpi_templates', function (Blueprint $table) {
            $table->id();
            $table->string('code', 30)->unique();
            $table->string('status', 10)->default('draft');
            $table->string('retired_reason', 500)->nullable();
            $table->unsignedBigInteger('retired_by')->nullable();
            $table->timestamp('retired_at')->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->timestamps();
        });

        // Versi: draft | active | discarded. Versi aktif dan terbuang terkunci (locked_at); open_key menjaga satu draf per template.
        Schema::create('kpi_template_versions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('template_id')->constrained('kpi_templates');
            $table->unsignedInteger('version');
            $table->string('status', 10)->default('draft');
            $table->string('name', 120);
            $table->string('description', 500)->nullable();
            $table->string('change_note', 500)->nullable();
            $table->string('open_key', 20)->nullable()->unique();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->unsignedBigInteger('last_edited_by')->nullable();
            $table->unsignedBigInteger('activated_by')->nullable();
            $table->timestamp('activated_at')->nullable();
            $table->timestamp('locked_at')->nullable();
            $table->timestamps();

            $table->unique(['template_id', 'version']);
        });

        // `key` tetap antar versi. Sumber otomatis menunjuk template laporan (dan kunci field angka untuk jumlah/rata-rata).
        Schema::create('kpi_indicators', function (Blueprint $table) {
            $table->id();
            $table->foreignId('version_id')->constrained('kpi_template_versions');
            $table->string('key', 40);
            $table->string('name', 150);
            $table->string('unit', 30)->nullable();
            $table->decimal('weight', 5, 2);
            $table->string('direction', 8);
            $table->string('source', 20);
            $table->foreignId('form_template_id')->nullable()->constrained('form_templates');
            $table->string('field_key', 40)->nullable();
            $table->unsignedSmallInteger('position');
            $table->timestamps();

            $table->unique(['version_id', 'key']);
        });

        // Satu penilaian per karyawan per bulan (active_key dilepas bila dibatalkan). Status: assigned | calculated | in_review | returned | final | cancelled.
        Schema::create('kpi_assessments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_id')->constrained('employees');
            $table->foreignId('assignment_id')->nullable()->constrained('assignments');
            $table->foreignId('project_id')->nullable()->constrained('projects');
            $table->foreignId('site_id')->nullable()->constrained('sites');
            $table->foreignId('template_id')->constrained('kpi_templates');
            $table->foreignId('template_version_id')->constrained('kpi_template_versions'); // dipin saat ditetapkan
            $table->string('period', 7); // YYYY-MM
            $table->date('period_start');
            $table->date('period_end');
            $table->string('status', 10)->default('assigned');
            $table->unsignedInteger('revision')->default(0); // revisi hasil terakhir; 0 = belum dihitung
            $table->string('active_key', 30)->nullable()->unique();
            $table->timestamp('submitted_at')->nullable();
            $table->unsignedBigInteger('decided_by')->nullable();
            $table->timestamp('decided_at')->nullable();
            $table->string('decision_note', 500)->nullable();
            $table->string('cancel_reason', 500)->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->unsignedBigInteger('last_edited_by')->nullable();
            $table->timestamps();

            $table->index(['period', 'status']);
            $table->index(['employee_id', 'period']);
        });

        // KPI-002: nilai target berversi dengan tanggal efektif; append-only.
        Schema::create('kpi_targets', function (Blueprint $table) {
            $table->id();
            $table->foreignId('assessment_id')->constrained('kpi_assessments');
            $table->foreignId('indicator_id')->constrained('kpi_indicators');
            $table->unsignedInteger('version');
            $table->decimal('value', 18, 4);
            $table->date('effective_from');
            $table->string('reason', 500)->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->timestamp('created_at')->nullable();

            $table->unique(['assessment_id', 'indicator_id', 'version']);
        });

        // Nilai manual (actual) dan ubah skor (override); append-only, baris terbaru per jenis yang berlaku; value null = dicabut.
        Schema::create('kpi_inputs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('assessment_id')->constrained('kpi_assessments');
            $table->foreignId('indicator_id')->constrained('kpi_indicators');
            $table->string('kind', 8);
            $table->decimal('value', 18, 4)->nullable();
            $table->string('note', 500);
            $table->unsignedBigInteger('created_by')->nullable();
            $table->timestamp('created_at')->nullable();

            $table->index(['assessment_id', 'indicator_id', 'kind']);
        });

        // KPI-004: salinan hasil per revisi (draft | submitted | returned | final). Yang sudah diputuskan terkunci.
        Schema::create('kpi_results', function (Blueprint $table) {
            $table->id();
            $table->foreignId('assessment_id')->constrained('kpi_assessments');
            $table->unsignedInteger('revision');
            $table->string('status', 10)->default('draft');
            $table->json('lines');
            $table->decimal('total', 18, 4)->nullable(); // null = belum lengkap, bukan nol
            $table->string('formula', 20);
            $table->json('parameters');
            $table->unsignedBigInteger('calculated_by')->nullable();
            $table->timestamp('calculated_at')->nullable();
            $table->unsignedBigInteger('submitted_by')->nullable();
            $table->timestamp('submitted_at')->nullable();
            $table->unsignedBigInteger('decided_by')->nullable();
            $table->timestamp('decided_at')->nullable();
            $table->string('decision_note', 500)->nullable();
            $table->timestamp('locked_at')->nullable();
            $table->timestamps();

            $table->unique(['assessment_id', 'revision']);
        });
    }

    public function down(): void
    {
        foreach (['kpi_results', 'kpi_inputs', 'kpi_targets', 'kpi_assessments', 'kpi_indicators', 'kpi_template_versions', 'kpi_templates'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
