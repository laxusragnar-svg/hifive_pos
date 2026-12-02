<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sales', function (Blueprint $table) {
            $table->string('status', 30)->default('paid')->after('payment_method');
            $table->decimal('refunded_total', 12, 2)->default(0)->after('status');
        });

        Schema::table('sale_items', function (Blueprint $table) {
            $table->decimal('refunded_quantity', 12, 2)->default(0)->after('quantity');
        });

        Schema::create('refunds', function (Blueprint $table) {
            $table->id();
            $table->foreignId('sale_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->decimal('total', 12, 2)->default(0);
            $table->timestamps();
        });

        Schema::create('refund_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('refund_id')->constrained()->cascadeOnDelete();
            $table->foreignId('sale_item_id')->constrained()->cascadeOnDelete();
            $table->foreignId('product_id')->nullable()->constrained()->nullOnDelete();
            $table->decimal('quantity', 12, 2)->default(0);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('refund_items');
        Schema::dropIfExists('refunds');
        Schema::table('sale_items', function (Blueprint $table) {
            $table->dropColumn('refunded_quantity');
        });
        Schema::table('sales', function (Blueprint $table) {
            $table->dropColumn(['status', 'refunded_total']);
        });
    }
};
