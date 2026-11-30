<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Satu penilaian kinerja per karyawan per bulan, di atas satu penilaian KPI. Status: draft | submitted | reviewed | returned | approved | published.
        Schema::create('per_reviews', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_id')->constrained('employees');
            $table->foreignId('kpi_assessment_id')->constrained('kpi_assessments');
            $table->foreignId('assignment_id')->nullable()->constrained('assignments');
            $table->foreignId('project_id')->nullable()->constrained('projects');
            $table->foreignId('site_id')->nullable()->constrained('sites');
            $table->string('period', 7);
            $table->date('period_start');
            $table->string('status', 10)->default('draft');
            $table->unsignedInteger('revision')->default(1);
            $table->unsignedInteger('published_revision')->nullable(); // yang dilihat karyawan; revisi baru tidak menggantikannya sebelum terbit
            $table->unsignedBigInteger('created_by')->nullable();
            $table->unsignedBigInteger('last_edited_by')->nullable();
            $table->timestamps();

            $table->unique(['employee_id', 'period']);
            $table->index(['period', 'status']);
        });

        // Satu baris per revisi, memuat salinan hasil KPI (BR-PER). Yang dikembalikan, diterbitkan, atau digantikan terkunci.
        Schema::create('per_review_versions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('review_id')->constrained('per_reviews');
            $table->unsignedInteger('revision');
            $table->string('status', 10)->default('draft');
            $table->foreignId('kpi_result_id')->constrained('kpi_results');
            $table->unsignedInteger('kpi_revision');
            $table->decimal('kpi_total', 18, 4);
            $table->json('kpi_lines');
            $table->string('kpi_formula', 20);
            $table->decimal('manual_score', 6, 2)->nullable();
            $table->string('manual_reason', 1000)->nullable();
            $table->text('feedback')->nullable();         // dibagikan ke karyawan setelah terbit
            $table->text('improvement_plan')->nullable(); // idem
            $table->string('evidence_path', 200)->nullable();
            $table->string('evidence_mime', 60)->nullable();
            $table->string('evidence_sha256', 64)->nullable();
            $table->unsignedBigInteger('evidence_by')->nullable();
            $table->json('contributors'); // yang ikut menyusun; tidak boleh menyetujui
            $table->string('revision_reason', 500)->nullable();
            $table->unsignedBigInteger('submitted_by')->nullable();
            $table->timestamp('submitted_at')->nullable();
            $table->unsignedBigInteger('reviewed_by')->nullable();
            $table->timestamp('reviewed_at')->nullable();
            $table->unsignedBigInteger('decided_by')->nullable();
            $table->timestamp('decided_at')->nullable();
            $table->string('decision_note', 500)->nullable();
            $table->unsignedBigInteger('published_by')->nullable();
            $table->timestamp('published_at')->nullable();
            $table->timestamp('locked_at')->nullable();
            $table->timestamps();

            $table->unique(['review_id', 'revision']);
        });

        // PER-002: catatan privat reviewer, per penulis. Tidak pernah ditampilkan ke karyawan.
        Schema::create('per_private_notes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('version_id')->constrained('per_review_versions');
            $table->unsignedBigInteger('author_id');
            $table->text('note')->nullable();
            $table->timestamps();

            $table->unique(['version_id', 'author_id']);
        });
    }

    public function down(): void
    {
        foreach (['per_private_notes', 'per_review_versions', 'per_reviews'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
