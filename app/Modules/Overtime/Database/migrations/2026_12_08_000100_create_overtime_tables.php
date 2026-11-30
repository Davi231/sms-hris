<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Batch ekspor payroll (OVT-004): satu lembur hanya pernah masuk satu batch.
        Schema::create('overtime_exports', function (Blueprint $table) {
            $table->id();
            $table->date('from_date');
            $table->date('to_date');
            $table->unsignedInteger('item_count');
            $table->unsignedInteger('total_minutes');
            $table->unsignedBigInteger('actor_id')->nullable();
            $table->timestamps();
        });

        // Lembur: rencana, realisasi, dan verifikasi disimpan terpisah (BR-OVT).
        // Status: draft | in_review | returned | rejected | cancelled | approved | realized | verified | declined | exported.
        Schema::create('overtime_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_id')->constrained('employees');
            $table->foreignId('project_id')->nullable()->constrained('projects');
            $table->foreignId('site_id')->nullable()->constrained('sites');
            $table->date('work_date');                                   // tanggal lokal saat lembur dimulai
            $table->string('timezone', 40);
            $table->dateTime('planned_start');                           // UTC
            $table->dateTime('planned_end');
            $table->unsignedSmallInteger('planned_minutes');
            $table->string('reason', 500);
            $table->json('flags');
            $table->string('status', 12)->default('draft');
            $table->unsignedInteger('version')->default(1);
            $table->string('decision_note', 500)->nullable();

            $table->dateTime('actual_start')->nullable();
            $table->dateTime('actual_end')->nullable();
            $table->string('actual_source', 10)->nullable();             // attendance | manual
            $table->unsignedSmallInteger('counted_minutes')->nullable(); // di dalam rencana, di luar jam shift
            $table->unsignedSmallInteger('excess_minutes')->nullable();  // di luar rencana
            $table->string('evidence_path', 200)->nullable();
            $table->string('evidence_mime', 60)->nullable();
            $table->string('evidence_sha256', 64)->nullable();
            $table->string('realization_note', 500)->nullable();
            $table->unsignedBigInteger('realized_by')->nullable();
            $table->timestamp('realized_at')->nullable();

            $table->unsignedSmallInteger('verified_minutes')->nullable(); // satu-satunya angka untuk payroll
            $table->unsignedBigInteger('verified_by')->nullable();
            $table->timestamp('verified_at')->nullable();
            $table->string('verification_note', 500)->nullable();
            $table->foreignId('export_id')->nullable()->constrained('overtime_exports');

            $table->unsignedBigInteger('created_by')->nullable();
            $table->unsignedBigInteger('last_edited_by')->nullable();
            $table->unsignedBigInteger('approved_by')->nullable();
            $table->timestamp('approved_at')->nullable();
            $table->unsignedBigInteger('cancelled_by')->nullable();
            $table->timestamp('cancelled_at')->nullable();
            $table->string('cancel_reason', 500)->nullable();
            $table->timestamps();

            $table->index(['employee_id', 'work_date']);
            $table->index(['site_id', 'status']);
            $table->index(['status', 'export_id', 'work_date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('overtime_requests');
        Schema::dropIfExists('overtime_exports');
    }
};
