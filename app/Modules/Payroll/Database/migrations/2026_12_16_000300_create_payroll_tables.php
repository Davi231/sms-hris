<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // PAY-001: struktur gaji individu berversi dan bertanggal efektif. Komponen terenkripsi.
        Schema::create('pay_salaries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_id')->constrained('employees');
            $table->unsignedInteger('version');
            $table->date('effective_from');
            $table->text('components'); // [{code,name,kind,category,amount,taxable}]
            $table->string('reason', 500);
            $table->unsignedBigInteger('created_by')->nullable();
            $table->timestamps();

            $table->unique(['employee_id', 'version']);
        });

        // PAY-002 / WF-PAY. type: regular (satu per bulan) | adjustment (menunjuk periode asal). regular_key mencegah run final ganda.
        Schema::create('pay_periods', function (Blueprint $table) {
            $table->id();
            $table->string('code', 30)->unique();
            $table->string('type', 12)->default('regular');
            $table->foreignId('source_id')->nullable()->constrained('pay_periods');
            $table->date('period_start');
            $table->date('period_end');
            $table->string('status', 16)->default('open');
            $table->string('regular_key', 20)->nullable()->unique();
            $table->unsignedInteger('revision')->default(1);
            $table->timestamp('cutoff_at')->nullable();
            $table->unsignedBigInteger('calculated_by')->nullable();
            $table->unsignedBigInteger('reviewed_by')->nullable();
            $table->unsignedBigInteger('approved_by')->nullable();
            $table->timestamp('approved_at')->nullable();
            $table->timestamp('published_at')->nullable();
            $table->timestamp('locked_at')->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->unsignedBigInteger('last_edited_by')->nullable();
            $table->timestamps();
        });

        // Snapshot input saat cut-off (H.2). Terenkripsi.
        Schema::create('pay_inputs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('period_id')->constrained('pay_periods');
            $table->foreignId('employee_id')->constrained('employees');
            $table->longText('data');
            $table->timestamps();

            $table->unique(['period_id', 'employee_id']);
        });

        Schema::create('pay_adjustments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('period_id')->constrained('pay_periods');
            $table->foreignId('employee_id')->constrained('employees');
            $table->string('code', 30);
            $table->string('name', 120);
            $table->string('kind', 10); // earning | deduction
            $table->text('amount');
            $table->boolean('taxable')->default(true);
            $table->string('reason', 500);
            $table->timestamp('removed_at')->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->timestamps();
        });

        Schema::create('pay_results', function (Blueprint $table) {
            $table->id();
            $table->foreignId('period_id')->constrained('pay_periods');
            $table->foreignId('employee_id')->constrained('employees');
            $table->string('status', 10); // ok | blocked
            $table->text('gross');
            $table->text('deductions');
            $table->text('net');
            $table->text('employer');
            $table->longText('lines');
            $table->json('issues');
            $table->timestamps();

            $table->unique(['period_id', 'employee_id']);
        });

        // PAY-006: satu pembayaran per karyawan per periode; referensi unik (retry tidak menggandakan).
        Schema::create('pay_payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('period_id')->constrained('pay_periods');
            $table->foreignId('employee_id')->constrained('employees');
            $table->string('reference', 40)->unique();
            $table->text('amount');
            $table->string('status', 10)->default('pending'); // pending | paid
            $table->string('bank_reference', 100)->nullable();
            $table->unsignedBigInteger('paid_by')->nullable();
            $table->timestamp('paid_at')->nullable();
            $table->timestamps();

            $table->unique(['period_id', 'employee_id']);
        });
    }

    public function down(): void
    {
        foreach (['pay_payments', 'pay_results', 'pay_adjustments', 'pay_inputs', 'pay_periods', 'pay_salaries'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
