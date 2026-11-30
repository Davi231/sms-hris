<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // ATS-001: lowongan dari permintaan tenaga yang disetujui. Status: draft | in_review | returned | rejected | published | closed | cancelled.
        // Isi yang sudah terbit tidak diubah. Tidak dihapus. Nama klien dan site tidak ditampilkan publik; lokasi publik diisi sendiri.
        Schema::create('ats_vacancies', function (Blueprint $table) {
            $table->id();
            $table->foreignId('manpower_request_id')->constrained('manpower_requests');
            $table->foreignId('project_id')->constrained('projects');
            $table->foreignId('site_id')->nullable()->constrained('sites');
            $table->foreignId('position_id')->constrained('org_positions');
            $table->string('title', 150);
            $table->string('location', 150);
            $table->text('description');
            $table->text('requirements');
            $table->unsignedInteger('quantity');
            $table->date('opens_on');
            $table->date('closes_on');
            $table->string('status', 10)->default('draft');
            $table->timestamp('published_at')->nullable();
            $table->string('closed_reason', 500)->nullable();
            $table->unsignedBigInteger('closed_by')->nullable();
            $table->timestamp('closed_at')->nullable();
            $table->string('decision_note', 500)->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->unsignedBigInteger('last_edited_by')->nullable();
            $table->timestamps();

            $table->index(['status', 'closes_on']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ats_vacancies');
    }
};
