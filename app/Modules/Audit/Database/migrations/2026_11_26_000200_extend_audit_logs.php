<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Menambah kolom saja (tidak mengubah baris lama: tabel append-only dengan trigger).
        Schema::table('audit_logs', function (Blueprint $table) {
            $table->string('module', 32)->nullable()->after('action');
            $table->char('correlation_id', 36)->nullable()->after('metadata');
            $table->index('module');
            $table->index('correlation_id');
        });

        // Domain audit = "objek audit" yang dapat dipakai sebagai scope (resource_type = audit_domain).
        Schema::create('audit_domains', function (Blueprint $table) {
            $table->id();
            $table->string('key', 32)->unique();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('audit_domains');

        Schema::table('audit_logs', function (Blueprint $table) {
            $table->dropIndex(['module']);
            $table->dropIndex(['correlation_id']);
            $table->dropColumn(['module', 'correlation_id']);
        });
    }
};
