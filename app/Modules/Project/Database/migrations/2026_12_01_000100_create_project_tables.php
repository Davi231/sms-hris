<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // 19 jenis layanan dalam 4 kelompok (PRD, profil perusahaan). TODO-DEC-01: daftar resmi menunggu client.
        Schema::create('service_types', function (Blueprint $table) {
            $table->id();
            $table->string('code', 40)->unique();
            $table->string('name', 100);
            $table->string('service_group', 12);                           // facility | security | support | agency
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        // Proyek (PRO-001). Status: draft | in_review | returned | rejected | cancelled | active | closing | closed. Tidak dihapus.
        Schema::create('projects', function (Blueprint $table) {
            $table->id();
            $table->string('code', 30)->unique();
            $table->string('name', 150);
            $table->foreignId('client_id')->constrained('clients');
            $table->foreignId('service_type_id')->constrained('service_types');
            $table->date('start_date');
            $table->date('end_date');
            $table->unsignedBigInteger('pic_user_id')->nullable();         // PIC internal (Operations)
            $table->string('status', 12)->default('draft');
            $table->unsignedBigInteger('created_by')->nullable();
            $table->unsignedBigInteger('last_edited_by')->nullable();
            $table->unsignedBigInteger('approved_by')->nullable();
            $table->timestamp('approved_at')->nullable();
            $table->timestamp('activated_at')->nullable();
            $table->timestamp('closing_at')->nullable();
            $table->timestamp('closed_at')->nullable();
            $table->string('close_reason', 500)->nullable();
            $table->timestamps();

            $table->index(['client_id', 'status']);
            $table->index('status');
        });

        // Site proyek (PRO-003): relasi eksplisit proyek-site; satu site boleh dipakai banyak proyek. site_id tanpa foreign key sampai modul SITE ada.
        Schema::create('project_sites', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained('projects');
            $table->unsignedBigInteger('site_id');
            $table->boolean('is_active')->default(true);                   // melepas = nonaktif, tautan tidak dihapus
            $table->unsignedBigInteger('linked_by')->nullable();
            $table->timestamp('linked_at')->nullable();
            $table->timestamp('unlinked_at')->nullable();
            $table->timestamps();

            $table->unique(['project_id', 'site_id']);
            $table->index('site_id');
        });

        // Kuota per posisi (+ site opsional) bertanggal efektif (PRO-002); berlaku sampai versi berikutnya. Disahkan lewat approval.
        Schema::create('project_quotas', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained('projects');
            $table->unsignedBigInteger('position_id');
            $table->unsignedBigInteger('site_id')->nullable();
            $table->string('slot_key', 40);                                // "posisi:site" (site 0 = tanpa site)
            $table->unsignedInteger('version');
            $table->unsignedInteger('quota');
            $table->date('effective_from');
            $table->string('status', 12)->default('draft');                // draft | in_review | returned | active | rejected | cancelled
            $table->string('change_reason', 500)->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->unsignedBigInteger('last_edited_by')->nullable();
            $table->unsignedBigInteger('approved_by')->nullable();
            $table->timestamp('approved_at')->nullable();
            $table->timestamps();

            $table->unique(['project_id', 'slot_key', 'version']);
            $table->index(['project_id', 'status']);
            $table->index('position_id');
        });

        // Riwayat perubahan proyek, append-only.
        Schema::create('project_changes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained('projects');
            $table->string('kind', 12);                                    // profile | status | site | quota
            $table->json('summary')->nullable();
            $table->string('reason', 500)->nullable();
            $table->unsignedBigInteger('actor_id')->nullable();
            $table->timestamp('created_at')->nullable();

            $table->index('project_id');
        });
    }

    public function down(): void
    {
        foreach (['project_changes', 'project_quotas', 'project_sites', 'projects', 'service_types'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
