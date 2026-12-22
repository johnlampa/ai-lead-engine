<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('reply_drafts', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('lead_id')->constrained()->cascadeOnDelete();
            $table->string('subject');
            $table->text('body');
            $table->string('source');
            $table->string('status')->index();
            $table->boolean('was_edited')->default(false);
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->timestamp('sent_at')->nullable();
            $table->timestamps();
        });

        Schema::create('lead_events', function (Blueprint $table) {
            $table->id();
            $table->foreignUlid('lead_id')->constrained()->cascadeOnDelete();
            $table->string('type');
            $table->json('context')->nullable();
            $table->timestamp('created_at');
        });

        Schema::create('ai_runs', function (Blueprint $table) {
            $table->id();
            $table->foreignUlid('lead_id')->nullable()->constrained()->cascadeOnDelete();
            $table->string('task');
            $table->string('provider');
            $table->string('model')->nullable();
            $table->unsignedInteger('input_tokens')->default(0);
            $table->unsignedInteger('output_tokens')->default(0);
            $table->decimal('cost', 12, 6)->default(0);
            $table->unsignedInteger('latency_ms');
            $table->string('error', 500)->nullable();
            $table->timestamp('created_at')->index();
        });

        Schema::create('workflow_errors', function (Blueprint $table) {
            $table->id();
            $table->string('workflow');
            $table->string('node')->nullable();
            $table->string('message', 1000);
            $table->string('execution_id')->nullable();
            $table->timestamp('created_at')->index();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('workflow_errors');
        Schema::dropIfExists('ai_runs');
        Schema::dropIfExists('lead_events');
        Schema::dropIfExists('reply_drafts');
    }
};
