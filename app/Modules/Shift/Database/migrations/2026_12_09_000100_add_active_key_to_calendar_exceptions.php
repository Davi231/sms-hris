<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Satu hari libur aktif per tanggal per site (0 = semua site), dijaga database: di READ COMMITTED pemeriksaan tidak mengunci celah.
        Schema::table('shift_calendar_exceptions', function (Blueprint $table) {
            $table->string('active_key', 40)->nullable()->unique();
        });

        // Baris lama: kunci hanya untuk baris aktif pertama tiap tanggal dan site; kembaran (bila ada) dibiarkan apa adanya.
        DB::table('shift_calendar_exceptions')->where('status', 'active')->orderBy('id')->get(['id', 'site_id', 'date'])
            ->groupBy(fn ($row) => ($row->site_id ?? 0).':'.substr((string) $row->date, 0, 10))
            ->each(fn ($rows, $key) => DB::table('shift_calendar_exceptions')->where('id', $rows->first()->id)->update(['active_key' => $key]));
    }

    public function down(): void
    {
        Schema::table('shift_calendar_exceptions', function (Blueprint $table) {
            $table->dropUnique(['active_key']);
            $table->dropColumn('active_key');
        });
    }
};
