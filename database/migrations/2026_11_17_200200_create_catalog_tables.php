<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('service_categories', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->string('slug')->unique();
            $table->text('description')->nullable();
            $table->boolean('is_active')->default(true);
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();
        });

        Schema::create('services', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('service_category_id')->constrained()->restrictOnDelete();
            $table->string('name');
            $table->string('slug')->unique();
            $table->text('description')->nullable();
            $table->text('problems_solved')->nullable();
            $table->text('included_work')->nullable();
            $table->text('excluded_work')->nullable();
            $table->text('requirements')->nullable();
            $table->unsignedInteger('estimated_duration_minutes')->nullable();
            $table->string('image_path')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->softDeletes();

            $table->index(['service_category_id', 'is_active']);
        });

        Schema::create('service_tasks', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('service_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();
        });

        Schema::create('modalities', function (Blueprint $table): void {
            $table->id();
            $table->string('code')->unique();
            $table->string('name');
            $table->text('description')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('service_modalities', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('service_id')->constrained()->cascadeOnDelete();
            $table->foreignId('modality_id')->constrained()->cascadeOnDelete();
            $table->timestamps();

            $table->unique(['service_id', 'modality_id']);
        });

        // Prices are time-versioned: a quotation snapshots the applicable row instead of
        // reading the current price, so historic accepted amounts never change.
        Schema::create('service_prices', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('service_id')->constrained()->cascadeOnDelete();
            $table->decimal('price', 12, 2);
            $table->char('currency', 3)->default('BOB');
            $table->timestamp('valid_from')->nullable();
            $table->timestamp('valid_to')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->index(['service_id', 'is_active', 'valid_from']);
        });

        Schema::create('diagnostic_prices', function (Blueprint $table): void {
            $table->id();
            $table->decimal('price', 12, 2);
            $table->char('currency', 3)->default('BOB');
            $table->timestamp('valid_from')->nullable();
            $table->timestamp('valid_to')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('pricing_settings', function (Blueprint $table): void {
            $table->id();
            $table->string('key')->unique();
            $table->json('value');
            $table->text('description')->nullable();
            $table->timestamps();
        });

        Schema::create('additional_charges', function (Blueprint $table): void {
            $table->id();
            $table->string('code')->unique();
            $table->string('name');
            $table->decimal('amount', 12, 2);
            $table->char('currency', 3)->default('BOB');
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('additional_charges');
        Schema::dropIfExists('pricing_settings');
        Schema::dropIfExists('diagnostic_prices');
        Schema::dropIfExists('service_prices');
        Schema::dropIfExists('service_modalities');
        Schema::dropIfExists('modalities');
        Schema::dropIfExists('service_tasks');
        Schema::dropIfExists('services');
        Schema::dropIfExists('service_categories');
    }
};
