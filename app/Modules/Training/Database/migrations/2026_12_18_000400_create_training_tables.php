<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('trn_courses', function (Blueprint $t) {
            $t->id();
            $t->string('code', 30)->unique();
            $t->string('name', 150);
            $t->string('provider', 150);
            $t->unsignedSmallInteger('valid_months')->nullable(); // null = sertifikat tanpa masa berlaku bawaan
            $t->foreignId('position_id')->nullable()->constrained('org_positions')->restrictOnDelete(); // wajib untuk jabatan ini
            $t->string('status', 10)->default('active');
            $t->timestamps();
        });

        Schema::create('trn_sessions', function (Blueprint $t) {
            $t->id();
            $t->foreignId('course_id')->constrained('trn_courses')->restrictOnDelete();
            $t->date('starts_on');
            $t->date('ends_on');
            $t->string('location', 150)->nullable();
            $t->unsignedBigInteger('created_by');
            $t->timestamps();
        });

        Schema::create('trn_participants', function (Blueprint $t) {
            $t->id();
            $t->foreignId('session_id')->constrained('trn_sessions')->restrictOnDelete();
            $t->foreignId('employee_id')->constrained('employees')->restrictOnDelete();
            $t->string('status', 12)->default('assigned'); // assigned | in_progress | completed | failed
            $t->string('score', 20)->nullable();
            $t->date('completed_on')->nullable();
            $t->string('evidence_path')->nullable();
            $t->string('evidence_name', 160)->nullable();
            $t->string('evidence_mime', 120)->nullable();
            $t->unsignedBigInteger('recorded_by')->nullable();
            $t->timestamps();
            $t->unique(['session_id', 'employee_id']);
        });

        Schema::create('trn_certificates', function (Blueprint $t) {
            $t->id();
            $t->foreignId('employee_id')->constrained('employees')->restrictOnDelete();
            $t->foreignId('course_id')->constrained('trn_courses')->restrictOnDelete();
            $t->foreignId('participant_id')->nullable()->constrained('trn_participants')->restrictOnDelete();
            $t->string('number', 80);
            $t->date('issued_on');
            $t->date('expires_on')->nullable();
            $t->string('file_path');
            $t->string('file_name', 160);
            $t->string('file_mime', 120);
            $t->unsignedBigInteger('previous_id')->nullable();
            $t->unsignedBigInteger('issued_by');
            $t->timestamps();
            $t->unique(['employee_id', 'course_id', 'number']);
        });
    }

    public function down(): void
    {
        foreach (['trn_certificates', 'trn_participants', 'trn_sessions', 'trn_courses'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
