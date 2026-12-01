<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasColumn('products', 'sku')) {
            Schema::table('products', function (Blueprint $table) {
                $table->dropUnique(['sku']);
                $table->dropColumn('sku');
            });
        }

        if (Schema::hasColumn('sale_items', 'sku')) {
            Schema::table('sale_items', function (Blueprint $table) {
                $table->dropColumn('sku');
            });
        }
    }

    public function down(): void
    {
        if (! Schema::hasColumn('products', 'sku')) {
            Schema::table('products', function (Blueprint $table) {
                $table->string('sku')->nullable()->unique()->after('name');
            });
        }

        if (! Schema::hasColumn('sale_items', 'sku')) {
            Schema::table('sale_items', function (Blueprint $table) {
                $table->string('sku')->nullable()->after('product_name');
            });
        }
    }
};
