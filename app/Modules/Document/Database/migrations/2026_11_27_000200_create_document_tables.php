<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Dokumen logis: metadata pemilik, kategori, dan atribut scope (denormalisasi untuk filter daftar yang terindeks).
        Schema::create('documents', function (Blueprint $table) {
            $table->id();
            $table->char('public_id', 26)->unique();
            $table->string('category', 40);
            $table->string('title', 160);
            $table->string('owner_type', 60);
            $table->unsignedBigInteger('owner_id')->nullable();
            $table->unsignedBigInteger('owner_user_id')->nullable();
            $table->unsignedBigInteger('unit_id')->nullable();
            $table->unsignedBigInteger('region_id')->nullable();
            $table->unsignedBigInteger('project_id')->nullable();
            $table->unsignedBigInteger('site_id')->nullable();
            $table->string('status', 10)->default('active');          // active | archived (tidak ada hard delete)
            $table->unsignedBigInteger('current_version_id')->nullable();
            $table->date('retention_until')->nullable();              // null = belum ada kebijakan retensi (TODO-DEC-08)
            $table->unsignedBigInteger('created_by');
            $table->timestamps();

            $table->index(['category', 'status']);
            $table->index('owner_user_id');
            $table->index(['owner_type', 'owner_id']);
        });

        // Versi file. Alur: quarantine -> available | rejected; available -> superseded | archived. Versi final tidak berubah isinya.
        Schema::create('document_versions', function (Blueprint $table) {
            $table->id();
            $table->char('public_id', 26)->unique();
            $table->foreignId('document_id')->constrained('documents');
            $table->unsignedInteger('version');
            $table->string('status', 12)->default('quarantine');
            $table->string('original_name', 190);                     // sudah disanitasi; bukan nama berkas di storage
            $table->string('extension', 10);
            $table->string('mime', 100);
            $table->unsignedBigInteger('size');
            $table->char('sha256', 64);
            $table->string('storage_path', 120)->nullable();          // acak; null setelah berkas ditolak dihapus
            $table->string('scan_engine', 40)->nullable();
            $table->string('scan_result', 12)->nullable();            // clean | infected | error
            $table->string('scan_detail', 200)->nullable();
            $table->timestamp('scanned_at')->nullable();
            $table->boolean('is_final')->default(false);
            $table->timestamp('finalized_at')->nullable();
            $table->unsignedBigInteger('uploaded_by');
            $table->timestamps();

            $table->unique(['document_id', 'version']);
            $table->index('status');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('document_versions');
        Schema::dropIfExists('documents');
    }
};
