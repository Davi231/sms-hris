<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
| Penyederhanaan login (CLAUDE.md "Keputusan pengguna yang menyimpang dari PRD", 2026-11-25):
|  - status akun hanya active/inactive (invited/suspended/revoked -> inactive);
|  - tanpa aktivasi/reset lewat token: tabel account_tokens dihapus;
|  - kolom must_change_password untuk password sementara dari admin.
*/
return new class extends Migration
{
    public function up(): void
    {
        DB::table('users')->whereIn('status', ['invited', 'suspended', 'revoked'])->update(['status' => 'inactive']);

        Schema::table('users', function (Blueprint $table) {
            $table->string('status', 16)->default('active')->change();
            $table->boolean('must_change_password')->default(false)->after('password_changed_at');
        });

        Schema::dropIfExists('account_tokens');
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('must_change_password');
            $table->string('status', 16)->default('invited')->change();
        });

        Schema::create('account_tokens', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users');
            $table->string('type', 20);
            $table->char('token_hash', 64)->unique();
            $table->timestamp('expires_at');
            $table->timestamp('used_at')->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->timestamp('created_at')->nullable();
        });
    }
};
