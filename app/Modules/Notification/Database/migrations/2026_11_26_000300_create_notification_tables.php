<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Inbox = sumber status (BR-09). Menyimpan PARAMETER, bukan teks jadi: dirender dengan bahasa penerima.
        Schema::create('inbox_messages', function (Blueprint $table) {
            $table->id();
            $table->char('public_id', 26)->unique();              // ULID untuk URL (opaque)
            $table->foreignId('recipient_id')->constrained('users');
            $table->string('event_key', 60);
            $table->json('params')->nullable();                     // sudah disaring ContentGuard
            $table->string('link_route', 80)->nullable();           // nama rute; izin diperiksa rute tujuan
            $table->json('link_params')->nullable();
            $table->string('dedup_key', 120)->nullable();
            $table->timestamp('read_at')->nullable();
            $table->timestamp('created_at')->nullable();

            $table->unique(['recipient_id', 'dedup_key']);
            $table->index(['recipient_id', 'read_at']);
        });

        // Delivery log kanal luar (NTF-004): Queued -> Sent/Failed -> Retry -> Delivered / Dead Letter.
        Schema::create('notification_deliveries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('message_id')->constrained('inbox_messages');
            $table->string('channel', 16);
            $table->string('status', 16)->default('queued');
            $table->unsignedSmallInteger('attempts')->default(0);
            $table->text('last_error')->nullable();                // sudah disamarkan dan dipotong
            $table->timestamp('next_attempt_at')->nullable();
            $table->timestamp('sent_at')->nullable();
            $table->timestamps();

            $table->unique(['message_id', 'channel']);              // retry tidak menggandakan pengiriman
            $table->index('status');
        });

        Schema::create('notification_preferences', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users');
            $table->string('channel', 16);
            $table->boolean('enabled')->default(true);
            $table->timestamps();
            $table->unique(['user_id', 'channel']);
        });

        // Aturan pengingat (NTF-003): tanpa repeat_minutes pengingat hanya sekali.
        Schema::create('reminder_rules', function (Blueprint $table) {
            $table->id();
            $table->string('event_key', 60);
            $table->string('source', 60);
            $table->unsignedInteger('after_minutes');
            $table->unsignedInteger('repeat_minutes')->nullable();
            $table->unsignedSmallInteger('max_repeats')->default(0);
            $table->boolean('enabled')->default(true);
            $table->timestamps();
        });

        Schema::create('reminder_log', function (Blueprint $table) {
            $table->id();
            $table->foreignId('rule_id')->constrained('reminder_rules');
            $table->string('subject_type', 60);
            $table->unsignedBigInteger('subject_id');
            $table->unsignedBigInteger('recipient_id');
            $table->unsignedSmallInteger('sent_count')->default(0);
            $table->timestamp('last_sent_at')->nullable();
            $table->unique(['rule_id', 'subject_type', 'subject_id', 'recipient_id'], 'reminder_log_unique');
        });
    }

    public function down(): void
    {
        foreach (['reminder_log', 'reminder_rules', 'notification_preferences', 'notification_deliveries', 'inbox_messages'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
