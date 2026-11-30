<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('off_cases', function (Blueprint $t) {
            $t->id();
            $t->foreignId('employee_id')->constrained('employees')->restrictOnDelete();
            $t->unsignedBigInteger('project_id')->nullable();
            $t->unsignedBigInteger('site_id')->nullable();
            $t->string('type', 16);
            $t->date('effective_date'); // hari kerja terakhir
            $t->string('reason', 1000);
            $t->string('status', 16)->default('draft');
            $t->unsignedInteger('version')->default(1);
            $t->timestamp('access_revoked_at')->nullable();
            $t->string('settlement_status', 10)->nullable(); // sent | reviewed
            $t->string('settlement_note', 1000)->nullable();
            $t->unsignedBigInteger('settlement_sent_by')->nullable();
            $t->unsignedBigInteger('settlement_reviewed_by')->nullable();
            $t->timestamp('settlement_reviewed_at')->nullable();
            $t->string('settlement_reference', 100)->nullable();
            $t->timestamp('offboarded_at')->nullable();
            $t->timestamp('archived_at')->nullable();
            $t->string('decision_note', 500)->nullable();
            $t->unsignedBigInteger('created_by');
            $t->unsignedBigInteger('last_edited_by')->nullable();
            $t->unsignedBigInteger('approved_by')->nullable();
            $t->timestamp('approved_at')->nullable();
            $t->string('open_key', 30)->nullable()->unique(); // satu proses berjalan per karyawan
            $t->timestamps();
        });

        Schema::create('off_items', function (Blueprint $t) {
            $t->id();
            $t->foreignId('case_id')->constrained('off_cases')->restrictOnDelete();
            $t->string('kind', 12); // manual | asset | assignment | access | schedule | ticket | claim
            $t->string('label', 200);
            $t->unsignedBigInteger('reference_id')->default(0);
            $t->string('status', 8)->default('pending'); // pending | done | waived
            $t->string('note', 500)->nullable();
            $t->unsignedBigInteger('done_by')->nullable();
            $t->timestamp('done_at')->nullable();
            $t->timestamps();
            $t->unique(['case_id', 'kind', 'reference_id', 'label'], 'off_items_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('off_items');
        Schema::dropIfExists('off_cases');
    }
};
