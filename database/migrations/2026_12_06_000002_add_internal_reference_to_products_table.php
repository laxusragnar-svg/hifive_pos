<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->string('internal_reference', 60)->nullable()->unique()->after('name');
        });

        DB::table('products')->orderBy('id')->select('id')->chunk(200, function ($products) {
            foreach ($products as $product) {
                DB::table('products')->where('id', $product->id)->update([
                    'internal_reference' => 'Hi5Item'.str_pad((string) $product->id, 5, '0', STR_PAD_LEFT),
                ]);
            }
        });
    }

    public function down(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->dropUnique(['internal_reference']);
            $table->dropColumn('internal_reference');
        });
    }
};
