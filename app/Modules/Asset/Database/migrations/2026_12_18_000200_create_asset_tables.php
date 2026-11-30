<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ast_assets', function (Blueprint $t) {
            $t->id();
            $t->string('code', 40)->unique();
            $t->string('name', 150);
            $t->string('type', 60);
            $t->string('kind', 12); // unit | consumable
            $t->string('condition', 10)->default('good');
            $t->string('status', 10)->default('available');
            $t->unsignedInteger('stock')->default(0); // hanya barang habis pakai
            $t->foreignId('site_id')->nullable()->constrained('sites')->restrictOnDelete();
            $t->string('note', 500)->nullable();
            $t->unsignedBigInteger('created_by');
            $t->timestamps();
        });

        Schema::create('ast_handovers', function (Blueprint $t) {
            $t->id();
            $t->foreignId('asset_id')->constrained('ast_assets')->restrictOnDelete();
            $t->foreignId('employee_id')->nullable()->constrained('employees')->restrictOnDelete();
            $t->foreignId('site_id')->nullable()->constrained('sites')->restrictOnDelete();
            $t->unsignedInteger('quantity')->default(1);
            $t->date('assigned_on');
            $t->string('condition_out', 10);
            $t->string('note', 500)->nullable();
            $t->unsignedBigInteger('handed_by');
            $t->date('returned_on')->nullable();
            $t->string('outcome', 10)->nullable(); // returned | damaged | lost | consumed
            $t->text('incident_report')->nullable();
            $t->string('incident_path')->nullable();
            $t->string('incident_name', 160)->nullable();
            $t->string('incident_mime', 120)->nullable();
            $t->unsignedBigInteger('received_by')->nullable();
            $t->string('open_key', 30)->nullable()->unique(); // satu pemegang aktif per unit
            $t->timestamps();
            $t->index(['employee_id', 'outcome']);
        });

        Schema::create('ast_stock_moves', function (Blueprint $t) {
            $t->id();
            $t->foreignId('asset_id')->constrained('ast_assets')->restrictOnDelete();
            $t->integer('change');
            $t->string('reason', 300);
            $t->unsignedBigInteger('actor_id');
            $t->timestamp('created_at')->nullable();
        });
    }

    public function down(): void
    {
        foreach (['ast_stock_moves', 'ast_handovers', 'ast_assets'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
