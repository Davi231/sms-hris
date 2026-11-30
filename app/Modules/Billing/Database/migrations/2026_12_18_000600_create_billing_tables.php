<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('bil_rates', function (Blueprint $t) {
            $t->id();
            $t->foreignId('project_id')->constrained('projects')->restrictOnDelete();
            $t->unsignedBigInteger('position_id')->nullable(); // null = tarif bawaan proyek
            $t->string('unit', 14); // person_month | person_day
            $t->unsignedBigInteger('rate');
            $t->date('effective_from');
            $t->unsignedBigInteger('created_by');
            $t->timestamps();
            $t->index(['project_id', 'effective_from']);
        });

        Schema::create('bil_invoices', function (Blueprint $t) {
            $t->id();
            $t->string('number', 60)->nullable()->unique();
            $t->foreignId('project_id')->constrained('projects')->restrictOnDelete();
            $t->string('kind', 12)->default('regular'); // regular | adjustment
            $t->foreignId('source_id')->nullable()->constrained('bil_invoices')->restrictOnDelete();
            $t->date('period_start');
            $t->date('period_end');
            $t->string('regular_key', 40)->nullable()->unique(); // satu invoice reguler aktif per proyek dan bulan
            $t->string('status', 12)->default('draft');
            $t->bigInteger('total')->default(0);
            $t->json('issues')->nullable();
            $t->string('note', 500)->nullable();
            $t->unsignedInteger('version')->default(1);
            $t->unsignedBigInteger('created_by');
            $t->unsignedBigInteger('last_edited_by')->nullable();
            $t->unsignedBigInteger('reviewed_by')->nullable();
            $t->unsignedBigInteger('approved_by')->nullable();
            $t->timestamp('approved_at')->nullable();
            $t->unsignedBigInteger('issued_by')->nullable();
            $t->timestamp('issued_at')->nullable();
            $t->timestamp('paid_at')->nullable();
            $t->string('payment_reference', 100)->nullable();
            $t->string('void_reason', 500)->nullable();
            $t->timestamps();
        });

        Schema::create('bil_lines', function (Blueprint $t) {
            $t->id();
            $t->foreignId('invoice_id')->constrained('bil_invoices')->restrictOnDelete();
            $t->unsignedBigInteger('position_id')->nullable();
            $t->unsignedBigInteger('site_id')->nullable();
            $t->string('description', 200);
            $t->string('unit', 14);
            $t->integer('quantity');
            $t->unsignedBigInteger('rate');
            $t->bigInteger('amount');
            $t->unsignedBigInteger('rate_id')->nullable();
            $t->string('source', 12); // calculated | adjustment
            $t->string('reason', 500)->nullable();
            $t->unsignedBigInteger('created_by');
            $t->timestamps();
        });

        Schema::create('bil_sequences', function (Blueprint $t) {
            $t->unsignedSmallInteger('year')->primary();
            $t->unsignedInteger('last_number')->default(0);
        });
    }

    public function down(): void
    {
        foreach (['bil_sequences', 'bil_lines', 'bil_invoices', 'bil_rates'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
