<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // ASM-001: rubrik berversi. Status: active | retired. Mengubah rubrik membuat versi baru; penilaian memegang versinya.
        Schema::create('asm_templates', function (Blueprint $table) {
            $table->id();
            $table->string('code', 30)->unique();
            $table->string('name', 120);
            $table->string('status', 10)->default('active');
            $table->unsignedInteger('current_version')->default(1);
            $table->unsignedBigInteger('created_by')->nullable();
            $table->timestamps();
        });

        Schema::create('asm_criteria', function (Blueprint $table) {
            $table->id();
            $table->foreignId('template_id')->constrained('asm_templates');
            $table->unsignedInteger('version');
            $table->string('name', 150);
            $table->decimal('weight', 5, 2);
            $table->unsignedInteger('max_score');
            $table->unsignedInteger('position');
            $table->timestamps();
        });

        // Status: assigned | in_progress | submitted (menunggu review) | returned | final.
        Schema::create('asm_assessments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('application_id')->constrained('car_applications');
            $table->foreignId('template_id')->constrained('asm_templates');
            $table->unsignedInteger('template_version');
            $table->foreignId('evaluator_id')->constrained('users');
            $table->string('status', 12)->default('assigned');
            $table->json('scores'); // criterion_id => nilai; yang belum diisi tidak ada (bukan nol)
            $table->decimal('total', 7, 2)->nullable();
            $table->string('summary', 2000)->nullable();
            $table->string('recommendation', 12)->nullable(); // recommend | hold | not_recommend; tidak mengubah status kandidat
            $table->string('decision_note', 500)->nullable();
            $table->unsignedBigInteger('decided_by')->nullable();
            $table->timestamp('decided_at')->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->unsignedBigInteger('last_edited_by')->nullable();
            $table->timestamps();

            $table->unique(['application_id', 'template_id', 'evaluator_id']);
        });
    }

    public function down(): void
    {
        foreach (['asm_assessments', 'asm_criteria', 'asm_templates'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
