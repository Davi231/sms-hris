<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            // "Email atau ID": ID = username (EMP kelak mengisinya dengan nomor karyawan).
            $table->string('username', 64)->nullable()->unique()->after('email');
            $table->string('status', 16)->default('invited')->after('password'); // WF-AUTH
            $table->string('account_type', 16)->default('staff')->after('status');
            // Tautan identitas (employee/pelamar), diisi modul EMP/CAR.
            $table->string('identity_type', 64)->nullable();
            $table->unsignedBigInteger('identity_id')->nullable();
            // MFA (TOTP). Rahasia dienkripsi lewat cast; tidak pernah masuk log.
            $table->text('two_factor_secret')->nullable();
            $table->timestamp('two_factor_confirmed_at')->nullable();
            $table->text('two_factor_recovery_codes')->nullable();   // hash, bukan teks asli
            $table->unsignedBigInteger('two_factor_last_timestep')->nullable(); // anti-replay TOTP
            $table->timestamp('password_changed_at')->nullable();
            $table->timestamp('last_login_at')->nullable();
            // Pencabutan: naikkan nilainya untuk membatalkan semua sesi lama / memaksa evaluasi ulang hak.
            $table->unsignedInteger('session_epoch')->default(1);
            $table->unsignedInteger('permission_version')->default(1);
            $table->timestamp('status_changed_at')->nullable();
            $table->string('status_reason', 255)->nullable();
            $table->softDeletes();

            $table->index(['status']);
            $table->index(['identity_type', 'identity_id']);
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropIndex(['status']);
            $table->dropIndex(['identity_type', 'identity_id']);
            $table->dropColumn(['username', 'status', 'account_type', 'identity_type', 'identity_id', 'two_factor_secret', 'two_factor_confirmed_at', 'two_factor_recovery_codes', 'two_factor_last_timestep', 'password_changed_at', 'last_login_at', 'session_epoch', 'permission_version', 'status_changed_at', 'status_reason', 'deleted_at']);
        });
    }
};
