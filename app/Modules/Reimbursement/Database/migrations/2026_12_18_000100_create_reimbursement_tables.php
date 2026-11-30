<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('rei_categories', function (Blueprint $t) {
            $t->id();
            $t->string('code', 30)->unique();
            $t->string('name', 120);
            $t->unsignedBigInteger('limit_amount')->nullable(); // TODO-DEC-04: null = batas belum ditetapkan
            $t->string('status', 10)->default('active');
            $t->timestamps();
        });

        Schema::create('rei_claims', function (Blueprint $t) {
            $t->id();
            $t->foreignId('employee_id')->constrained('employees')->restrictOnDelete();
            $t->foreignId('category_id')->constrained('rei_categories')->restrictOnDelete();
            $t->unsignedBigInteger('project_id')->nullable();
            $t->unsignedBigInteger('site_id')->nullable();
            $t->date('expense_date');
            $t->unsignedBigInteger('amount');
            $t->string('description', 500);
            $t->string('evidence_path');
            $t->string('evidence_name', 160);
            $t->string('evidence_mime', 120);
            $t->string('evidence_sha256', 64)->index();
            $t->json('flags')->nullable();
            $t->string('status', 20)->default('draft');
            $t->unsignedInteger('version')->default(1);
            $t->string('channel', 10)->nullable(); // finance | payroll
            $t->foreignId('pay_period_id')->nullable()->constrained('pay_periods')->restrictOnDelete();
            $t->unsignedBigInteger('pay_adjustment_id')->nullable();
            $t->string('payment_reference', 100)->nullable();
            $t->timestamp('paid_at')->nullable();
            $t->unsignedBigInteger('paid_by')->nullable();
            $t->string('paid_key', 64)->nullable()->unique(); // satu bukti hanya dapat dibayar sekali
            $t->string('decision_note', 500)->nullable();
            $t->unsignedBigInteger('created_by');
            $t->unsignedBigInteger('last_edited_by')->nullable();
            $t->unsignedBigInteger('approved_by')->nullable();
            $t->timestamp('approved_at')->nullable();
            $t->timestamps();
            $t->index(['employee_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('rei_claims');
        Schema::dropIfExists('rei_categories');
    }
};
