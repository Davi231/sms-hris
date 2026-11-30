<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Master unit: id dan kode stabil. Nama, induk, dan status aktif hidup di versi bertanggal efektif (TODO-DEC-01: struktur resmi).
        Schema::create('org_units', function (Blueprint $table) {
            $table->id();
            $table->string('code', 30)->unique();
            $table->string('type', 20);                                   // department | service_group (ORG-001)
            $table->unsignedBigInteger('created_by')->nullable();
            $table->timestamps();
        });

        // Versi lifecycle: draft | in_review | returned | active | rejected | cancelled. Tidak dihapus, baris lama tidak diubah.
        Schema::create('org_unit_versions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('unit_id')->constrained('org_units');
            $table->unsignedInteger('version');
            $table->string('name', 120);
            $table->unsignedBigInteger('parent_unit_id')->nullable();
            $table->boolean('is_active')->default(true);                  // false = Inactive mulai tanggal efektif
            $table->date('effective_from');
            $table->string('status', 12)->default('draft');
            $table->string('change_reason', 500)->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->unsignedBigInteger('last_edited_by')->nullable();
            $table->unsignedBigInteger('approved_by')->nullable();
            $table->timestamp('approved_at')->nullable();
            $table->timestamps();

            $table->unique(['unit_id', 'version']);
            $table->index(['unit_id', 'status', 'effective_from']);
            $table->index('parent_unit_id');
        });

        Schema::create('org_positions', function (Blueprint $table) {
            $table->id();
            $table->string('code', 30)->unique();                         // ORG-002: kode unik
            $table->unsignedBigInteger('created_by')->nullable();
            $table->timestamps();
        });

        Schema::create('org_position_versions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('position_id')->constrained('org_positions');
            $table->unsignedInteger('version');
            $table->string('name', 120);
            $table->unsignedBigInteger('unit_id');
            $table->unsignedSmallInteger('level');
            $table->boolean('is_active')->default(true);
            $table->date('effective_from');
            $table->string('status', 12)->default('draft');
            $table->string('change_reason', 500)->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->unsignedBigInteger('last_edited_by')->nullable();
            $table->unsignedBigInteger('approved_by')->nullable();
            $table->timestamp('approved_at')->nullable();
            $table->timestamps();

            $table->unique(['position_id', 'version']);
            $table->index(['position_id', 'status', 'effective_from']);
            $table->index('unit_id');
        });

        // Atasan (ORG-003) antar akun pengguna (TODO-DEC-01: pemetaan employee oleh EMP). supervisor null = tanpa atasan mulai tanggal itu.
        Schema::create('org_supervisor_links', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('subject_user_id');
            $table->unsignedBigInteger('supervisor_user_id')->nullable();
            $table->date('effective_from');
            $table->string('status', 12)->default('draft');
            $table->string('change_reason', 500)->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->unsignedBigInteger('last_edited_by')->nullable();
            $table->unsignedBigInteger('approved_by')->nullable();
            $table->timestamp('approved_at')->nullable();
            $table->timestamps();

            $table->index(['subject_user_id', 'status', 'effective_from']);
            $table->index(['supervisor_user_id', 'status']);
        });
    }

    public function down(): void
    {
        foreach (['org_supervisor_links', 'org_position_versions', 'org_positions', 'org_unit_versions', 'org_units'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
