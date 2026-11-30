<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Siapa saja yang membentuk invoice, dan karyawan yang harus ditagih lewat baris manual. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('bil_invoices', function (Blueprint $t) {
            $t->json('contributors')->nullable()->after('issues');
            $t->json('manual_items')->nullable()->after('contributors');
            $t->string('manual_note', 500)->nullable()->after('manual_items');
        });
    }

    public function down(): void
    {
        Schema::table('bil_invoices', fn (Blueprint $t) => $t->dropColumn(['contributors', 'manual_items', 'manual_note']));
    }
};
