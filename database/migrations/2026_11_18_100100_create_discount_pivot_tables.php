<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('promotion_modalities', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('promotion_id')->constrained()->cascadeOnDelete();
            $table->foreignId('modality_id')->constrained()->cascadeOnDelete();
            $table->timestamps();

            $table->unique(['promotion_id', 'modality_id']);
        });

        Schema::create('combo_modalities', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('combo_id')->constrained()->cascadeOnDelete();
            $table->foreignId('modality_id')->constrained()->cascadeOnDelete();
            $table->timestamps();

            $table->unique(['combo_id', 'modality_id']);
        });

        Schema::create('coupon_services', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('coupon_id')->constrained()->cascadeOnDelete();
            $table->foreignId('service_id')->constrained()->cascadeOnDelete();
            $table->timestamps();

            $table->unique(['coupon_id', 'service_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('coupon_services');
        Schema::dropIfExists('combo_modalities');
        Schema::dropIfExists('promotion_modalities');
    }
};
