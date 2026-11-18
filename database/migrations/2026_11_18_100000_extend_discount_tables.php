<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('promotions', function (Blueprint $table): void {
            $table->foreignId('service_category_id')->nullable()->after('applies_to')->constrained('service_categories')->nullOnDelete();
            $table->foreignId('customer_id')->nullable()->after('service_category_id')->constrained('customers')->nullOnDelete();
            $table->unsignedInteger('min_quantity')->default(1)->after('customer_id');
            $table->decimal('min_amount', 12, 2)->nullable()->after('min_quantity');
        });

        Schema::table('combos', function (Blueprint $table): void {
            $table->decimal('discount_amount', 12, 2)->default(0)->after('promotional_price');
        });

        Schema::table('coupons', function (Blueprint $table): void {
            $table->text('description')->nullable()->after('code');
            $table->decimal('max_discount_amount', 12, 2)->nullable()->after('discount_value');
            $table->boolean('is_cumulative')->default(false)->after('uses_per_customer');
        });
    }

    public function down(): void
    {
        Schema::table('coupons', function (Blueprint $table): void {
            $table->dropColumn(['description', 'max_discount_amount', 'is_cumulative']);
        });

        Schema::table('combos', function (Blueprint $table): void {
            $table->dropColumn('discount_amount');
        });

        Schema::table('promotions', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('service_category_id');
            $table->dropConstrainedForeignId('customer_id');
            $table->dropColumn(['min_quantity', 'min_amount']);
        });
    }
};
