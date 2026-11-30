<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Definisi workflow: berversi, bertanggal efektif, per jenis transaksi dan scope (APR-001).
        Schema::create('approval_workflows', function (Blueprint $table) {
            $table->id();
            $table->string('transaction_type', 60);
            $table->string('name', 120);
            $table->string('scope_type', 20)->default('company');
            $table->string('resource_type', 40)->nullable();
            $table->unsignedBigInteger('scope_ref')->nullable();
            $table->string('scope_key', 80)->default('company');   // company | site:9 | resource:batch:4 (kunci unik berversi)
            $table->unsignedInteger('version')->default(1);
            $table->string('status', 10)->default('draft');          // draft | active | retired (tidak dihapus)
            $table->date('effective_from')->nullable();
            $table->date('effective_to')->nullable();
            $table->boolean('separation_of_duties')->default(true);  // TODO-DEC-04/06 untuk payroll/kontrak
            $table->unsignedBigInteger('created_by')->nullable();
            $table->unsignedBigInteger('last_edited_by')->nullable();
            $table->unsignedBigInteger('activated_by')->nullable();
            $table->timestamp('activated_at')->nullable();
            $table->timestamps();

            $table->unique(['transaction_type', 'scope_key', 'version']);
            $table->index(['transaction_type', 'status']);
        });

        // Satu baris = satu slot approver. Posisi sama = paralel (semua slot wajib); posisi berbeda = berurutan.
        Schema::create('approval_workflow_steps', function (Blueprint $table) {
            $table->id();
            $table->foreignId('workflow_id')->constrained('approval_workflows');
            $table->unsignedSmallInteger('position');
            $table->unsignedSmallInteger('slot')->default(1);
            $table->string('name', 120);
            $table->string('permission', 60);                         // approver = pemegang permission + scope (RBAC)
            $table->string('fallback_permission', 60)->default('APR.fallback');
            $table->unique(['workflow_id', 'position', 'slot']);
        });

        Schema::create('approval_requests', function (Blueprint $table) {
            $table->id();
            $table->char('public_id', 26)->unique();
            $table->string('transaction_type', 60);
            $table->string('subject_type', 150);
            $table->unsignedBigInteger('subject_id');
            $table->unsignedInteger('subject_version')->default(1);
            $table->string('subject_label', 120)->nullable();
            $table->unsignedBigInteger('requester_id');
            $table->foreignId('workflow_id')->constrained('approval_workflows');
            $table->json('workflow_snapshot');                         // snapshot workflow saat diajukan (tidak berubah)
            $table->json('scope_attributes')->nullable();              // snapshot atribut scope transaksi
            $table->string('status', 12)->default('in_review');       // in_review | approved | rejected | returned | cancelled
            $table->unsignedSmallInteger('current_position')->default(0);
            $table->unsignedInteger('lock_version')->default(1);       // naik di tiap transisi; deteksi konflik
            $table->unsignedBigInteger('previous_request_id')->nullable();
            $table->timestamp('submitted_at')->nullable();
            $table->timestamp('decided_at')->nullable();
            $table->unsignedBigInteger('finalized_by')->nullable();
            $table->timestamps();

            $table->index('status');
            $table->index(['subject_type', 'subject_id']);
            $table->index('requester_id');
        });

        // Keputusan append-only: aktor, atas nama siapa, alasan, waktu, versi transaksi (F.3).
        Schema::create('approval_decisions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('request_id')->constrained('approval_requests');
            $table->unsignedSmallInteger('position');
            $table->unsignedSmallInteger('slot');
            $table->unsignedBigInteger('actor_id');
            $table->unsignedBigInteger('on_behalf_of')->nullable();
            $table->boolean('via_fallback')->default(false);
            $table->string('decision', 8);                              // approve | reject | return | cancel
            $table->text('reason')->nullable();
            $table->unsignedInteger('request_version')->default(1);
            $table->timestamp('decided_at');
            $table->timestamp('created_at')->nullable();

            $table->unique(['request_id', 'position', 'slot']);          // satu slot terisi sekali
            $table->unique(['request_id', 'position', 'actor_id']);      // satu orang tidak mengisi dua slot
        });

        Schema::create('approval_delegations', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('delegator_id');
            $table->unsignedBigInteger('delegate_id');
            $table->json('transaction_types');                          // batas kewenangan: jenis transaksi (nominal: TODO-DEC-04)
            $table->date('effective_from');
            $table->date('effective_to');
            $table->string('status', 10)->default('active');           // active | revoked
            $table->string('reason', 255)->nullable();
            $table->timestamp('revoked_at')->nullable();
            $table->timestamps();
            $table->index(['delegate_id', 'status']);
        });
    }

    public function down(): void
    {
        foreach (['approval_delegations', 'approval_decisions', 'approval_requests', 'approval_workflow_steps', 'approval_workflows'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
