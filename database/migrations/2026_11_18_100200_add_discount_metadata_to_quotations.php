<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('quotations', function (Blueprint $table): void {
            $table->foreignId('coupon_id')->nullable()->after('created_by')->constrained('coupons')->nullOnDelete();
            $table->decimal('manual_discount_amount', 12, 2)->default(0)->after('discount_total');
            $table->text('manual_discount_reason')->nullable()->after('manual_discount_amount');
            $table->foreignId('manual_discount_authorized_by')->nullable()->after('manual_discount_reason')->constrained('users')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('quotations', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('coupon_id');
            $table->dropConstrainedForeignId('manual_discount_authorized_by');
            $table->dropColumn(['manual_discount_amount', 'manual_discount_reason']);
        });
    }
};
