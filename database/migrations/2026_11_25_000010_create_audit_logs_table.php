<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('audit_logs', function (Blueprint $table) {
            $table->id();
            $table->timestamp('occurred_at', 6)->useCurrent();
            $table->unsignedBigInteger('actor_id')->nullable(); // tanpa FK: log tidak bergantung pada tabel lain
            $table->string('action', 100);
            $table->string('object_type', 150)->nullable();
            $table->string('object_id', 64)->nullable();
            $table->unsignedInteger('object_version')->nullable();
            $table->string('result', 16)->default('success'); // success | denied | failed
            $table->boolean('critical')->default(false);
            $table->json('scope')->nullable();
            $table->string('ip', 45)->nullable();
            $table->json('metadata')->nullable(); // sudah disamarkan (Redactor)

            $table->index(['action', 'occurred_at']);
            $table->index(['actor_id', 'occurred_at']);
            $table->index(['object_type', 'object_id']);
        });

        // Append-only di tingkat database (MySQL/MariaDB). Butuh hak TRIGGER bagi user DB migrasi.
        if (in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
            DB::unprepared("CREATE TRIGGER audit_logs_no_update BEFORE UPDATE ON audit_logs FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'audit_logs is append-only'");
            DB::unprepared("CREATE TRIGGER audit_logs_no_delete BEFORE DELETE ON audit_logs FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'audit_logs is append-only'");
        }
    }

    public function down(): void
    {
        if (in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
            DB::unprepared('DROP TRIGGER IF EXISTS audit_logs_no_update');
            DB::unprepared('DROP TRIGGER IF EXISTS audit_logs_no_delete');
        }

        Schema::dropIfExists('audit_logs');
    }
};
