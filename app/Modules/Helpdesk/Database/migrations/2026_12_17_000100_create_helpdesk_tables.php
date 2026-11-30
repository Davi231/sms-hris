<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('hlp_categories', function (Blueprint $t) {
            $t->id();
            $t->string('code', 40)->unique();
            $t->string('name', 120);
            $t->string('queue', 20);
            $t->string('default_priority', 10)->default('normal');
            $t->unsignedSmallInteger('first_response_hours')->nullable(); // TODO-DEC-07: null = SLA belum ditetapkan
            $t->unsignedSmallInteger('resolve_hours')->nullable();
            $t->string('status', 10)->default('active');
            $t->timestamps();
        });

        Schema::create('hlp_tickets', function (Blueprint $t) {
            $t->id();
            $t->string('number', 30)->unique();
            $t->foreignId('employee_id')->constrained('employees')->restrictOnDelete();
            $t->foreignId('category_id')->constrained('hlp_categories')->restrictOnDelete();
            $t->string('queue', 20);
            $t->boolean('fallback')->default(false);
            $t->unsignedBigInteger('unit_id')->nullable();
            $t->unsignedBigInteger('project_id')->nullable();
            $t->unsignedBigInteger('site_id')->nullable();
            $t->string('subject', 150);
            $t->string('priority', 10)->default('normal');
            $t->string('status', 20)->default('open');
            $t->foreignId('assigned_to')->nullable()->constrained('users')->restrictOnDelete();
            $t->timestamp('first_response_due_at')->nullable();
            $t->timestamp('resolve_due_at')->nullable();
            $t->timestamp('first_responded_at')->nullable();
            $t->timestamp('resolved_at')->nullable();
            $t->timestamp('closed_at')->nullable();
            $t->timestamp('escalated_at')->nullable();
            $t->text('resolution')->nullable();
            $t->timestamps();
            $t->index(['queue', 'status']);
            $t->index(['employee_id', 'status']);
        });

        Schema::create('hlp_messages', function (Blueprint $t) {
            $t->id();
            $t->foreignId('ticket_id')->constrained('hlp_tickets')->restrictOnDelete();
            $t->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $t->boolean('from_agent')->default(false);
            $t->text('body');
            $t->string('attachment_path')->nullable();
            $t->string('attachment_name', 160)->nullable();
            $t->string('attachment_mime', 120)->nullable();
            $t->string('attachment_sha256', 64)->nullable();
            $t->timestamp('created_at')->nullable();
        });

        Schema::create('hlp_events', function (Blueprint $t) {
            $t->id();
            $t->foreignId('ticket_id')->constrained('hlp_tickets')->restrictOnDelete();
            $t->foreignId('user_id')->nullable()->constrained('users')->restrictOnDelete(); // null = sistem
            $t->string('action', 20);
            $t->string('from_status', 20)->nullable();
            $t->string('to_status', 20);
            $t->text('reason')->nullable();
            $t->timestamp('created_at')->nullable();
        });
    }

    public function down(): void
    {
        foreach (['hlp_events', 'hlp_messages', 'hlp_tickets', 'hlp_categories'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
