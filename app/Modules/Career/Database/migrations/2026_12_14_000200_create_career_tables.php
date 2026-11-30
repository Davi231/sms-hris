<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // CAR-002: profil pelamar beserta persetujuan privasi berversi. Tanpa NIK, rekening, atau foto (dokumen sensitif bertahap).
        Schema::create('car_profiles', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained('users');
            $table->string('phone', 30);
            $table->string('city', 100);
            $table->string('last_education', 150);
            $table->text('experience')->nullable();
            $table->unsignedInteger('consent_version');
            $table->timestamp('consented_at');
            $table->timestamps();
        });

        // CAR-003/004. Status: submitted | in_process | completed | withdrawn. active_key menjaga satu lamaran aktif per pelamar per lowongan.
        Schema::create('car_applications', function (Blueprint $table) {
            $table->id();
            $table->foreignId('vacancy_id')->constrained('ats_vacancies');
            $table->foreignId('user_id')->constrained('users');
            $table->string('reference', 20)->unique();
            $table->string('status', 10)->default('submitted');
            $table->string('active_key', 40)->nullable()->unique();
            $table->json('snapshot'); // data profil saat dikirim
            $table->text('cover_note')->nullable();
            $table->string('cv_path', 200);
            $table->string('cv_mime', 100);
            $table->string('cv_sha256', 64);
            $table->string('cv_name', 160);
            $table->unsignedInteger('consent_version');
            $table->timestamp('submitted_at');
            $table->timestamp('withdrawn_at')->nullable();
            $table->string('withdraw_reason', 500)->nullable();
            $table->timestamps();

            $table->index(['vacancy_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('car_applications');
        Schema::dropIfExists('car_profiles');
    }
};
