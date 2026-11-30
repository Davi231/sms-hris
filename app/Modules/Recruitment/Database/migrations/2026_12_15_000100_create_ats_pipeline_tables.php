<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // ATS-003: tahap per jenis layanan (null = bawaan). Dinonaktifkan, tidak dihapus; riwayat menyimpan nama tahap saat itu.
        Schema::create('ats_stages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('service_type_id')->nullable()->constrained('service_types');
            $table->string('name', 80);
            $table->unsignedInteger('position');
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        // Satu proses seleksi per lamaran. outcome: null (berjalan) | rejected | hired. Satu employee per lamaran (UAT-ATS).
        Schema::create('ats_candidacies', function (Blueprint $table) {
            $table->id();
            $table->foreignId('application_id')->unique()->constrained('car_applications');
            $table->foreignId('vacancy_id')->constrained('ats_vacancies');
            $table->foreignId('stage_id')->nullable()->constrained('ats_stages');
            $table->string('stage_name', 80)->nullable();
            $table->string('outcome', 10)->nullable();
            $table->string('outcome_reason', 500)->nullable();
            $table->foreignId('hired_employee_id')->nullable()->constrained('employees');
            $table->timestamp('hired_at')->nullable();
            $table->timestamps();
        });

        Schema::create('ats_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('candidacy_id')->constrained('ats_candidacies');
            $table->string('type', 20);
            $table->string('detail', 200)->nullable();
            $table->string('note', 500)->nullable();
            $table->unsignedBigInteger('actor_id')->nullable();
            $table->timestamp('created_at')->nullable();
        });

        Schema::create('ats_interviews', function (Blueprint $table) {
            $table->id();
            $table->foreignId('candidacy_id')->constrained('ats_candidacies');
            $table->dateTime('scheduled_at'); // UTC; tampil WIB
            $table->string('place', 200);
            $table->string('interviewer', 150)->nullable();
            $table->string('status', 10)->default('scheduled'); // scheduled | done | cancelled
            $table->string('result', 1000)->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->timestamps();
        });

        // ATS-004. Status: draft | in_review | returned | rejected | offered | accepted | declined | withdrawn.
        Schema::create('ats_offers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('candidacy_id')->constrained('ats_candidacies');
            $table->string('position_title', 150);
            $table->date('start_date');
            $table->date('expires_on');
            $table->string('note', 1000)->nullable();
            $table->string('status', 10)->default('draft');
            $table->string('response_note', 500)->nullable();
            $table->timestamp('responded_at')->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->unsignedBigInteger('last_edited_by')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        foreach (['ats_offers', 'ats_interviews', 'ats_events', 'ats_candidacies', 'ats_stages'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
