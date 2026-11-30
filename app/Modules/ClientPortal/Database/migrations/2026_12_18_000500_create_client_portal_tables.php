<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('cpt_feedback', function (Blueprint $t) {
            $t->id();
            $t->foreignId('project_id')->constrained('projects')->restrictOnDelete();
            $t->foreignId('site_id')->nullable()->constrained('sites')->restrictOnDelete();
            $t->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $t->unsignedTinyInteger('rating')->nullable();
            $t->string('message', 2000);
            $t->string('status', 10)->default('new'); // new | responded
            $t->string('response', 2000)->nullable();
            $t->unsignedBigInteger('responded_by')->nullable();
            $t->timestamp('responded_at')->nullable();
            $t->timestamps();
            $t->index(['project_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('cpt_feedback');
    }
};
