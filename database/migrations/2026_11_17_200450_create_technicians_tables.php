<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('technicians', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained()->cascadeOnDelete();
            $table->boolean('is_active')->default(true);
            $table->unsignedSmallInteger('max_daily_visits')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();
        });

        Schema::create('technician_specialties', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('technician_id')->constrained()->cascadeOnDelete();
            $table->foreignId('service_category_id')->constrained()->cascadeOnDelete();
            $table->timestamps();

            $table->unique(['technician_id', 'service_category_id']);
        });

        Schema::create('technician_availability', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('technician_id')->constrained()->cascadeOnDelete();
            $table->unsignedTinyInteger('day_of_week');
            $table->time('start_time');
            $table->time('end_time');
            $table->boolean('is_available')->default(true);
            $table->timestamps();

            $table->unique(['technician_id', 'day_of_week', 'start_time'], 'tech_availability_slot_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('technician_availability');
        Schema::dropIfExists('technician_specialties');
        Schema::dropIfExists('technicians');
    }
};
