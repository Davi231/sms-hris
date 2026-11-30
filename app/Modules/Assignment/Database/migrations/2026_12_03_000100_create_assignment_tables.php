<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Penempatan (ASN-001). Status planned/active/ended dihitung dari tanggal menurut zona site; hanya pembatalan yang disimpan. Tidak dihapus.
        Schema::create('assignments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_id')->constrained('employees');
            $table->foreignId('project_id')->constrained('projects');
            $table->foreignId('site_id')->constrained('sites');
            $table->foreignId('position_id')->constrained('org_positions');
            $table->unsignedBigInteger('supervisor_user_id')->nullable();
            $table->string('location_mode', 8)->default('site');           // site (ikuti site) | mobile (SITE-003)
            $table->date('start_date');                                    // tanggal lokal site, inklusif
            $table->date('end_date');                                      // inklusif
            $table->foreignId('previous_assignment_id')->nullable()->constrained('assignments'); // mutasi
            $table->date('previous_end_date')->nullable();                 // akhir penempatan asal sebelum mutasi, untuk pemulihan
            $table->timestamp('cancelled_at')->nullable();
            $table->string('cancel_reason', 500)->nullable();
            $table->string('reason', 500)->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->unsignedBigInteger('last_edited_by')->nullable();
            $table->timestamps();

            $table->index(['employee_id', 'start_date']);
            $table->index(['project_id', 'end_date']);
            $table->index(['site_id', 'end_date']);
            $table->index('position_id');
        });

        // Riwayat penempatan, append-only.
        Schema::create('assignment_changes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('assignment_id')->constrained('assignments');
            $table->string('kind', 12);                                    // created | mutated | ended | cancelled | restored
            $table->json('summary')->nullable();
            $table->string('reason', 500)->nullable();
            $table->unsignedBigInteger('actor_id')->nullable();
            $table->timestamp('created_at')->nullable();

            $table->index('assignment_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('assignment_changes');
        Schema::dropIfExists('assignments');
    }
};
