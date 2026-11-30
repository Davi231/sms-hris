<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('system_parameters', function (Blueprint $table) {
            // Draft -> Validated -> Approved (Effective/Retired diturunkan dari tanggal dan versi, baris lama tidak diubah).
            $table->string('status', 12)->default('draft')->after('version');
            $table->unsignedBigInteger('last_edited_by')->nullable()->after('created_by');
            $table->unsignedBigInteger('validated_by')->nullable();
            $table->timestamp('validated_at')->nullable();
            $table->unsignedBigInteger('approved_by')->nullable();
            $table->timestamp('approved_at')->nullable();
            $table->string('change_reason', 500)->nullable();
            $table->string('return_reason', 500)->nullable();
            $table->unsignedInteger('source_version')->nullable(); // rollback: versi yang disalin

            $table->index(['key', 'status']);
        });

        // Baris yang sudah ada sebelum alur persetujuan dianggap sudah berlaku.
        DB::table('system_parameters')->update(['status' => 'approved']);
    }

    public function down(): void
    {
        Schema::table('system_parameters', function (Blueprint $table) {
            $table->dropIndex(['key', 'status']);
            $table->dropColumn(['status', 'last_edited_by', 'validated_by', 'validated_at', 'approved_by', 'approved_at', 'change_reason', 'return_reason', 'source_version']);
        });
    }
};
