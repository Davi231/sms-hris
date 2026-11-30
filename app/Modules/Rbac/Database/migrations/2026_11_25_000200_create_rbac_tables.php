<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('permissions', function (Blueprint $table) {
            $table->id();
            $table->string('key', 60)->unique();      // MODUL.aksi, mis. PAY.approve
            $table->string('module', 12);
            $table->string('action', 40);
            $table->boolean('is_critical')->default(false); // penugasan butuh persetujuan orang kedua
            $table->timestamps();
            $table->index('module');
        });

        Schema::create('roles', function (Blueprint $table) {
            $table->id();
            $table->string('key', 60)->unique();
            $table->string('name', 120);
            $table->string('description', 500)->nullable();
            $table->boolean('requires_mfa')->default(true);
            $table->string('scope_hint', 20)->nullable();  // petunjuk scope umum untuk form penugasan
            $table->unsignedBigInteger('current_version_id')->nullable();
            $table->timestamp('revoked_at')->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });

        // Perubahan hak = versi baru: draft -> reviewed -> active -> superseded.
        Schema::create('role_versions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('role_id')->constrained('roles');
            $table->unsignedInteger('version');
            $table->string('status', 12)->default('draft');
            $table->boolean('requires_mfa')->default(true);
            $table->string('note', 500)->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->unsignedBigInteger('last_edited_by')->nullable(); // pembuat perubahan terakhir: tidak boleh mereviu
            $table->unsignedBigInteger('reviewed_by')->nullable();
            $table->timestamp('reviewed_at')->nullable();
            $table->timestamp('activated_at')->nullable();
            $table->timestamps();
            $table->unique(['role_id', 'version']);
        });

        Schema::create('role_version_permissions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('role_version_id')->constrained('role_versions')->cascadeOnDelete();
            $table->string('permission_key', 60);
            $table->unique(['role_version_id', 'permission_key']);
        });

        Schema::create('role_version_fields', function (Blueprint $table) {
            $table->id();
            $table->foreignId('role_version_id')->constrained('role_versions')->cascadeOnDelete();
            $table->string('field_key', 60);     // mis. employee.salary
            $table->string('level', 8);          // view | edit
            $table->unique(['role_version_id', 'field_key']);
        });

        // Penugasan role ke user. Scope menempel di SINI (per penugasan), tidak digabung lintas penugasan.
        Schema::create('role_assignments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users');
            $table->foreignId('role_id')->constrained('roles');
            $table->date('effective_from');
            $table->date('effective_to')->nullable();
            $table->string('status', 20)->default('active'); // pending_approval | active | rejected | revoked
            $table->unsignedBigInteger('granted_by')->nullable();
            $table->unsignedBigInteger('approved_by')->nullable();
            $table->timestamp('approved_at')->nullable();
            $table->unsignedBigInteger('revoked_by')->nullable();
            $table->timestamp('revoked_at')->nullable();
            $table->string('reason', 500)->nullable();
            $table->timestamps();
            $table->index(['user_id', 'status']);
        });

        Schema::create('assignment_scopes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('assignment_id')->constrained('role_assignments')->cascadeOnDelete();
            $table->string('scope_type', 20);
            $table->string('resource_type', 40)->nullable();
            $table->unsignedBigInteger('scope_ref')->nullable();
        });
    }

    public function down(): void
    {
        foreach (['assignment_scopes', 'role_assignments', 'role_version_fields', 'role_version_permissions', 'role_versions', 'roles', 'permissions'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
