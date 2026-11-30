<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Master wilayah untuk scope `region` (RBAC-002). TODO-DEC-01: struktur wilayah menunggu client; tidak ada data bawaan.
        Schema::create('regions', function (Blueprint $table) {
            $table->id();
            $table->string('code', 30)->unique();
            $table->string('name', 100);
            $table->boolean('is_active')->default(true);                   // dinonaktifkan, tidak dihapus
            $table->timestamps();
        });

        // Site (SITE-001). Status: draft | active | inactive. Tidak dihapus.
        Schema::create('sites', function (Blueprint $table) {
            $table->id();
            $table->string('code', 30)->unique();
            $table->string('name', 150);
            $table->string('address', 500);
            $table->string('timezone', 40);                                // Asia/Jakarta | Asia/Makassar | Asia/Jayapura
            $table->foreignId('region_id')->nullable()->constrained('regions');
            $table->unsignedBigInteger('pic_user_id')->nullable();         // PIC internal
            $table->string('status', 12)->default('draft');
            $table->unsignedBigInteger('created_by')->nullable();
            $table->unsignedBigInteger('last_edited_by')->nullable();
            $table->timestamp('activated_at')->nullable();
            $table->timestamp('deactivated_at')->nullable();
            $table->string('deactivation_reason', 500)->nullable();
            $table->timestamps();

            $table->index('status');
            $table->index('region_id');
        });

        // Kebijakan lokasi per tanggal efektif (SITE-002/003). Mode fixed = geofence; mobile = tanpa geofence (TODO-DEC-02).
        Schema::create('site_geofences', function (Blueprint $table) {
            $table->id();
            $table->foreignId('site_id')->constrained('sites');
            $table->unsignedInteger('version');
            $table->string('mode', 8);                                     // fixed | mobile
            $table->decimal('latitude', 10, 7)->nullable();
            $table->decimal('longitude', 10, 7)->nullable();
            $table->unsignedInteger('radius_m')->nullable();
            $table->date('effective_from');                                // tanggal lokal site
            $table->date('effective_to')->nullable();
            $table->string('reason', 500)->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->timestamps();

            $table->unique(['site_id', 'version']);
            $table->index(['site_id', 'effective_from']);
        });

        // Riwayat perubahan site, append-only.
        Schema::create('site_changes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('site_id')->constrained('sites');
            $table->string('kind', 12);                                    // profile | status | geofence
            $table->json('summary')->nullable();
            $table->string('reason', 500)->nullable();
            $table->unsignedBigInteger('actor_id')->nullable();
            $table->timestamp('created_at')->nullable();

            $table->index('site_id');
        });

        // Tabel PRO dibuat sebelum SITE ada: foreign key site_id menyusul di sini.
        foreach (['project_sites', 'project_quotas'] as $name) {
            Schema::table($name, fn (Blueprint $table) => $table->foreign('site_id')->references('id')->on('sites'));
        }
    }

    public function down(): void
    {
        foreach (['project_sites', 'project_quotas'] as $name) {
            Schema::table($name, fn (Blueprint $table) => $table->dropForeign(['site_id']));
        }

        foreach (['site_changes', 'site_geofences', 'sites', 'regions'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
