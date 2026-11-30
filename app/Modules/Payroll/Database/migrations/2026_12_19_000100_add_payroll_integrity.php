<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Pencabut komponen koreksi, penanda file bank sudah diunduh, dan arsip perhitungan sebelum diganti. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('pay_adjustments', fn (Blueprint $t) => $t->unsignedBigInteger('removed_by')->nullable()->after('removed_at'));
        Schema::table('pay_payments', function (Blueprint $t) {
            $t->timestamp('exported_at')->nullable()->after('status');
            $t->unsignedBigInteger('exported_by')->nullable()->after('exported_at');
        });
        Schema::create('pay_revisions', function (Blueprint $t) {
            $t->id();
            $t->foreignId('period_id')->constrained('pay_periods');
            $t->unsignedInteger('revision');
            $t->string('event', 20); // recalculate | reopen | void_export
            $t->longText('data'); // terenkripsi
            $t->unsignedBigInteger('actor_id');
            $t->timestamp('created_at')->nullable();
            $t->index(['period_id', 'id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('pay_revisions');
        Schema::table('pay_payments', fn (Blueprint $t) => $t->dropColumn(['exported_at', 'exported_by']));
        Schema::table('pay_adjustments', fn (Blueprint $t) => $t->dropColumn('removed_by'));
    }
};
