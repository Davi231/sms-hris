<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Master template laporan (FRM): tidak dihapus; dipensiunkan. Status: draft (belum pernah terbit) | published | retired.
        Schema::create('form_templates', function (Blueprint $table) {
            $table->id();
            $table->string('code', 30)->unique();
            $table->string('status', 10)->default('draft');
            $table->date('retired_on')->nullable();
            $table->string('retired_reason', 500)->nullable();
            $table->unsignedBigInteger('retired_by')->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->timestamps();
        });

        // Versi: draft | published | discarded. open_key menjaga satu draf per template; versi terbit dan terbuang terkunci (locked_at).
        Schema::create('form_template_versions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('template_id')->constrained('form_templates');
            $table->unsignedInteger('version');
            $table->string('status', 10)->default('draft');
            $table->string('name', 120);
            $table->string('description', 500)->nullable();
            $table->date('effective_from')->nullable();
            $table->string('change_note', 500)->nullable();
            $table->string('discard_reason', 500)->nullable();
            $table->string('open_key', 20)->nullable()->unique();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->unsignedBigInteger('last_edited_by')->nullable();
            $table->unsignedBigInteger('published_by')->nullable();
            $table->timestamp('published_at')->nullable();
            $table->timestamp('locked_at')->nullable();
            $table->timestamps();

            $table->unique(['template_id', 'version']);
        });

        // Field milik satu versi. `key` tetap antar versi agar laporan dan KPI merujuk field yang sama.
        Schema::create('form_fields', function (Blueprint $table) {
            $table->id();
            $table->foreignId('version_id')->constrained('form_template_versions');
            $table->string('key', 40);
            $table->string('label', 150);
            $table->string('type', 12);
            $table->boolean('required')->default(false);
            $table->string('help', 255)->nullable();
            $table->unsignedSmallInteger('max_length')->nullable();
            $table->decimal('min_value', 18, 4)->nullable();
            $table->decimal('max_value', 18, 4)->nullable();
            $table->json('options')->nullable();
            $table->unsignedTinyInteger('min_photos')->nullable();
            $table->unsignedTinyInteger('max_photos')->nullable();
            $table->unsignedSmallInteger('position');
            $table->timestamps();

            $table->unique(['version_id', 'key']);
        });

        // FRM-003: berlaku per layanan, proyek, atau individu, bertanggal efektif. Status: active | cancelled (belum sempat berjalan).
        Schema::create('form_assignments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('template_id')->constrained('form_templates');
            $table->string('target_type', 10);
            $table->foreignId('service_type_id')->nullable()->constrained('service_types');
            $table->foreignId('project_id')->nullable()->constrained('projects');
            $table->foreignId('employee_id')->nullable()->constrained('employees');
            $table->date('starts_on');
            $table->date('ends_on')->nullable();
            $table->string('status', 10)->default('active');
            $table->string('end_reason', 500)->nullable();
            $table->unsignedBigInteger('ended_by')->nullable();
            $table->timestamp('ended_at')->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->timestamps();

            $table->index(['target_type', 'status', 'starts_on']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('form_assignments');
        Schema::dropIfExists('form_fields');
        Schema::dropIfExists('form_template_versions');
        Schema::dropIfExists('form_templates');
    }
};
