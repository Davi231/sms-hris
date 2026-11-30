<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Batas kategori bertanggal efektif (aturan 3) dan salinan pengajuan sebelum diajukan ulang. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('rei_category_limits', function (Blueprint $t) {
            $t->id();
            $t->foreignId('category_id')->constrained('rei_categories')->restrictOnDelete();
            $t->unsignedBigInteger('limit_amount')->nullable(); // TODO-DEC-04: null = tanpa batas yang ditetapkan
            $t->date('effective_from');
            $t->unsignedBigInteger('created_by')->nullable();
            $t->timestamp('created_at')->nullable();
            $t->index(['category_id', 'effective_from']);
        });

        // Batas lama dipindahkan sebagai versi pertama. Kolom rei_categories.limit_amount dibiarkan, tetapi tidak dipakai lagi.
        foreach (DB::table('rei_categories')->whereNotNull('limit_amount')->get() as $row) {
            DB::table('rei_category_limits')->insert(['category_id' => $row->id, 'limit_amount' => $row->limit_amount, 'effective_from' => '2000-01-01', 'created_at' => now()]);
        }

        Schema::create('rei_claim_versions', function (Blueprint $t) {
            $t->id();
            $t->foreignId('claim_id')->constrained('rei_claims')->restrictOnDelete();
            $t->unsignedInteger('version');
            $t->unsignedBigInteger('category_id');
            $t->date('expense_date');
            $t->unsignedBigInteger('amount');
            $t->string('description', 500);
            $t->string('evidence_path');
            $t->string('evidence_name', 160);
            $t->string('evidence_mime', 120);
            $t->string('evidence_sha256', 64);
            $t->json('flags')->nullable();
            $t->string('decision_note', 500)->nullable();
            $t->timestamp('created_at')->nullable();
            $t->unique(['claim_id', 'version']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('rei_claim_versions');
        Schema::dropIfExists('rei_category_limits');
    }
};
