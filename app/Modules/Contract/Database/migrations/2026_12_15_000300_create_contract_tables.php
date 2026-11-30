<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // CTR-001: template. Status: draft | active | retired.
        Schema::create('ctr_templates', function (Blueprint $table) {
            $table->id();
            $table->string('code', 30)->unique();
            $table->string('name', 120);
            $table->string('type', 10); // pkwt | pkwtt | other
            $table->string('status', 10)->default('draft');
            $table->timestamps();
        });

        // Versi template: draft | in_review | returned | rejected | approved. Yang disahkan tidak diubah.
        Schema::create('ctr_template_versions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('template_id')->constrained('ctr_templates');
            $table->unsignedInteger('version');
            $table->longText('body');
            $table->string('status', 10)->default('draft');
            $table->unsignedBigInteger('created_by')->nullable();
            $table->unsignedBigInteger('last_edited_by')->nullable();
            $table->unsignedBigInteger('approved_by')->nullable();
            $table->timestamp('approved_at')->nullable();
            $table->timestamps();

            $table->unique(['template_id', 'version']);
        });

        // CTR-002..005. Status: generated | in_review | returned | approved | sent | signed | terminated | cancelled. Aktif/berakhir diturunkan dari tanggal.
        Schema::create('ctr_contracts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_id')->constrained('employees');
            $table->foreignId('template_id')->constrained('ctr_templates');
            $table->foreignId('template_version_id')->constrained('ctr_template_versions');
            $table->foreignId('project_id')->nullable()->constrained('projects');
            $table->foreignId('site_id')->nullable()->constrained('sites');
            $table->foreignId('parent_id')->nullable()->constrained('ctr_contracts');
            $table->string('number', 80)->nullable()->unique();
            $table->date('start_date');
            $table->date('end_date')->nullable();
            $table->decimal('salary_amount', 15, 2)->nullable();
            $table->string('status', 12)->default('generated');
            $table->text('data');            // salinan data gabung (terenkripsi)
            $table->longText('body');        // isi yang digabung (terenkripsi); terkunci setelah disetujui
            $table->timestamp('locked_at')->nullable();
            $table->unsignedBigInteger('approved_by')->nullable();
            $table->timestamp('sent_at')->nullable();
            $table->date('signed_on')->nullable();
            $table->string('evidence_path', 200)->nullable();
            $table->string('evidence_mime', 60)->nullable();
            $table->date('terminated_on')->nullable();
            $table->string('reason', 500)->nullable();
            $table->timestamp('reminded_at')->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->unsignedBigInteger('last_edited_by')->nullable();
            $table->timestamps();

            $table->index(['employee_id', 'status']);
        });

        Schema::create('ctr_sequences', function (Blueprint $table) {
            $table->unsignedInteger('year')->primary();
            $table->unsignedInteger('last_number')->default(0);
        });
    }

    public function down(): void
    {
        foreach (['ctr_sequences', 'ctr_contracts', 'ctr_template_versions', 'ctr_templates'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
