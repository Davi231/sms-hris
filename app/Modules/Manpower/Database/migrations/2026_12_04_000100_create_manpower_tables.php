<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Permintaan tenaga (MAN-001): pesanan mengisi kuota proyek. Status: draft | in_review | returned | rejected | cancelled | approved | closed.
        // "Terisi sebagian/terisi" dihitung dari penautan. Tidak dihapus.
        Schema::create('manpower_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained('projects');
            $table->foreignId('position_id')->constrained('org_positions');
            $table->foreignId('site_id')->nullable()->constrained('sites');
            $table->unsignedInteger('quantity');
            $table->date('target_date');
            $table->string('type', 12)->default('new');                    // new | replacement
            $table->foreignId('parent_request_id')->nullable()->constrained('manpower_requests'); // MAN-004
            $table->foreignId('replaced_assignment_id')->nullable()->constrained('assignments');
            $table->string('reason', 500);
            $table->string('overfill_reason', 500)->nullable();            // diisi pemegang MAN.review bila melebihi kekurangan
            $table->string('status', 12)->default('draft');
            $table->unsignedInteger('version')->default(1);
            $table->unsignedBigInteger('created_by')->nullable();
            $table->unsignedBigInteger('last_edited_by')->nullable();
            $table->unsignedBigInteger('approved_by')->nullable();
            $table->timestamp('approved_at')->nullable();
            $table->timestamp('closed_at')->nullable();
            $table->string('close_reason', 500)->nullable();               // alasan tutup atau batal
            $table->timestamps();

            $table->index(['project_id', 'position_id', 'status']);
            $table->index('site_id');
            $table->index('replaced_assignment_id');
        });

        // Penempatan yang mengisi permintaan. Satu penempatan hanya satu tautan aktif (dijaga di Action dengan row lock); melepas = unlinked_at.
        Schema::create('manpower_fills', function (Blueprint $table) {
            $table->id();
            $table->foreignId('request_id')->constrained('manpower_requests');
            $table->foreignId('assignment_id')->constrained('assignments');
            $table->unsignedBigInteger('linked_by')->nullable();
            $table->timestamp('linked_at');
            $table->unsignedBigInteger('unlinked_by')->nullable();
            $table->timestamp('unlinked_at')->nullable();
            $table->string('unlink_reason', 500)->nullable();
            $table->timestamps();

            $table->index(['request_id', 'unlinked_at']);
            $table->index(['assignment_id', 'unlinked_at']);
        });

        // Riwayat permintaan, append-only.
        Schema::create('manpower_changes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('request_id')->constrained('manpower_requests');
            $table->string('kind', 12);                                    // saved | status | linked | unlinked | replacement
            $table->json('summary')->nullable();
            $table->string('reason', 500)->nullable();
            $table->unsignedBigInteger('actor_id')->nullable();
            $table->timestamp('created_at')->nullable();

            $table->index('request_id');
        });
    }

    public function down(): void
    {
        foreach (['manpower_changes', 'manpower_fills', 'manpower_requests'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
