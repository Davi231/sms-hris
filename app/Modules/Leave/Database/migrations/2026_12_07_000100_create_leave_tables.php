<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Jenis cuti/izin (LEV-001). Tidak ada data bawaan: jenis dan kuota belum diputuskan (TODO-DEC-02). Dinonaktifkan, tidak dihapus.
        Schema::create('leave_types', function (Blueprint $table) {
            $table->id();
            $table->string('code', 30)->unique();
            $table->string('name', 100);
            $table->boolean('uses_balance');
            $table->boolean('requires_attachment');
            $table->boolean('is_paid');                                 // masukan payroll; aturan upahnya milik PAY (TODO-DEC-04)
            $table->string('status', 10)->default('active');
            $table->unsignedBigInteger('created_by')->nullable();
            $table->unsignedBigInteger('last_edited_by')->nullable();
            $table->timestamp('deactivated_at')->nullable();
            $table->string('deactivation_reason', 500)->nullable();
            $table->timestamps();
        });

        Schema::create('leave_balances', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_id')->constrained('employees');
            $table->foreignId('leave_type_id')->constrained('leave_types');
            $table->date('period_start');
            $table->date('period_end');
            $table->unsignedBigInteger('created_by')->nullable();
            $table->timestamps();

            $table->unique(['employee_id', 'leave_type_id', 'period_start'], 'leave_balance_period_unique');
        });

        // Permintaan cuti. Status: draft | in_review | returned | rejected | cancelled | approved.
        Schema::create('leave_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_id')->constrained('employees');
            $table->foreignId('leave_type_id')->constrained('leave_types');
            $table->foreignId('balance_id')->nullable()->constrained('leave_balances');
            $table->foreignId('project_id')->nullable()->constrained('projects');   // penempatan pada tanggal mulai (scope)
            $table->foreignId('site_id')->nullable()->constrained('sites');
            $table->date('start_date');
            $table->date('end_date');
            $table->unsignedSmallInteger('days');
            $table->string('reason', 500);
            $table->string('attachment_path', 200)->nullable();
            $table->string('attachment_mime', 60)->nullable();
            $table->string('attachment_sha256', 64)->nullable();
            $table->string('status', 12)->default('draft');
            $table->unsignedInteger('version')->default(1);
            $table->string('decision_note', 500)->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->unsignedBigInteger('last_edited_by')->nullable();
            $table->unsignedBigInteger('approved_by')->nullable();
            $table->timestamp('approved_at')->nullable();
            $table->unsignedBigInteger('cancelled_by')->nullable();
            $table->timestamp('cancelled_at')->nullable();
            $table->string('cancel_reason', 500)->nullable();
            $table->timestamps();

            $table->index(['employee_id', 'status']);
            $table->index(['site_id', 'status']);
        });

        // Tanggal yang dihitung, per versi pengajuan. active_key (unik) terisi selama menunggu atau disetujui: dua cuti tidak bisa menempati tanggal yang sama.
        Schema::create('leave_request_days', function (Blueprint $table) {
            $table->id();
            $table->foreignId('request_id')->constrained('leave_requests');
            $table->foreignId('employee_id')->constrained('employees');
            $table->unsignedInteger('version');
            $table->date('date');
            $table->string('active_key', 40)->nullable()->unique();
            $table->timestamps();

            $table->index(['employee_id', 'date']);
        });

        // Buku mutasi saldo, append-only. tersedia = jumlah(entitled) - jumlah(reserved) - jumlah(used).
        Schema::create('leave_balance_entries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('balance_id')->constrained('leave_balances');
            $table->string('kind', 8);                                   // grant | adjust | reserve | release | use | restore
            $table->integer('entitled')->default(0);
            $table->integer('reserved')->default(0);
            $table->integer('used')->default(0);
            $table->foreignId('request_id')->nullable()->constrained('leave_requests');
            $table->string('reason', 500)->nullable();
            $table->unsignedBigInteger('actor_id')->nullable();
            $table->timestamp('created_at')->nullable();
        });
    }

    public function down(): void
    {
        foreach (['leave_balance_entries', 'leave_request_days', 'leave_requests', 'leave_balances', 'leave_types'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
