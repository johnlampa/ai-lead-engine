<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('leads', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->string('idempotency_key')->unique();
            $table->string('source');
            $table->string('name');
            $table->string('email')->index();
            $table->string('phone')->nullable()->index();
            $table->text('message');
            $table->string('status')->index();
            $table->foreignUlid('duplicate_of_id')->nullable()->constrained('leads')->nullOnDelete();

            $table->string('intent')->nullable();
            $table->decimal('confidence', 3, 2)->nullable();
            $table->string('summary', 500)->nullable();
            $table->unsignedInteger('budget')->nullable();
            $table->unsignedTinyInteger('bedrooms')->nullable();
            $table->string('city')->nullable();
            $table->string('timeframe')->nullable();
            $table->boolean('urgent')->default(false);
            $table->string('qualified_by')->nullable();

            $table->unsignedTinyInteger('score')->nullable();
            $table->string('priority')->nullable();
            $table->json('score_reasons')->nullable();

            $table->string('crm_status')->default('not_required');
            $table->string('crm_contact_id')->nullable();
            $table->string('crm_deal_id')->nullable();

            $table->timestamp('processed_at')->nullable();
            $table->timestamps();
        });

        Schema::create('lead_listing', function (Blueprint $table) {
            $table->foreignUlid('lead_id')->constrained()->cascadeOnDelete();
            $table->foreignId('listing_id')->constrained()->cascadeOnDelete();
            $table->unsignedTinyInteger('rank');
            $table->primary(['lead_id', 'listing_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('lead_listing');
        Schema::dropIfExists('leads');
    }
};
