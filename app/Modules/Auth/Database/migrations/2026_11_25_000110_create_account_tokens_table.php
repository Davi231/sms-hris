<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Token aktivasi dan reset password: sekali pakai, berumur pendek, hanya hash yang disimpan.
        Schema::create('account_tokens', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users');
            $table->string('type', 20);               // activation | password_reset
            $table->char('token_hash', 64)->unique(); // sha256 dari token (token asli tidak disimpan)
            $table->timestamp('expires_at');
            $table->timestamp('used_at')->nullable(); // terpakai atau dibatalkan (token baru/aksi selesai)
            $table->unsignedBigInteger('created_by')->nullable();
            $table->timestamp('created_at')->nullable();

            $table->index(['user_id', 'type', 'used_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('account_tokens');
    }
};
