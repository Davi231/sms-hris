<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Master klien (CLI-001). Kode unik dan tidak berubah; status draft | active | inactive; tidak pernah dihapus (aturan 9).
        Schema::create('clients', function (Blueprint $table) {
            $table->id();
            $table->string('code', 30)->unique();
            $table->string('name', 150);
            $table->text('address')->nullable();
            $table->string('status', 10)->default('draft');
            $table->timestamp('activated_at')->nullable();
            $table->timestamp('deactivated_at')->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->timestamps();

            $table->index('status');
            $table->index('name');
        });

        // Kontak klien (CLI-002); tepat satu PIC utama aktif per klien. Dinonaktifkan, tidak dihapus.
        Schema::create('client_contacts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('client_id')->constrained('clients');
            $table->string('name', 150);
            $table->string('position', 100)->nullable();
            $table->string('phone', 30)->nullable();
            $table->string('email', 190)->nullable();
            $table->boolean('is_primary')->default(false);
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->index(['client_id', 'is_active']);
        });

        // Riwayat status (CLI-003): siapa, kapan, dari mana ke mana, alasan, lewat jalur biasa atau override.
        Schema::create('client_status_history', function (Blueprint $table) {
            $table->id();
            $table->foreignId('client_id')->constrained('clients');
            $table->string('from_status', 10)->nullable();
            $table->string('to_status', 10);
            $table->string('reason', 500)->nullable();
            $table->string('via', 10)->default('direct');              // direct | override
            $table->unsignedBigInteger('actor_id')->nullable();
            $table->unsignedBigInteger('close_request_id')->nullable();
            $table->timestamp('created_at')->nullable();

            $table->index('client_id');
        });

        // Permintaan penutupan paksa (override resmi, EX-CLI) lewat approval APR.
        Schema::create('client_close_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('client_id')->constrained('clients');
            $table->string('status', 12)->default('draft');            // draft | in_review | returned | approved | rejected | cancelled
            $table->string('reason', 500);
            $table->json('projects_snapshot')->nullable();             // proyek aktif saat diajukan (snapshot untuk pemutus)
            $table->unsignedBigInteger('created_by')->nullable();
            $table->unsignedBigInteger('last_edited_by')->nullable();
            $table->unsignedBigInteger('approved_by')->nullable();
            $table->timestamp('approved_at')->nullable();
            $table->timestamps();

            $table->index(['client_id', 'status']);
        });
    }

    public function down(): void
    {
        foreach (['client_close_requests', 'client_status_history', 'client_contacts', 'clients'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
