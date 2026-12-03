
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
            $table->string('unit_type', 50)->default('pcs')->after('category');
            $table->decimal('cost', 10, 2)->default(0)->after('price');
        });

        DB::table('products')->update([
            'cost' => DB::raw('ROUND(price * 0.6, 2)'),
            'unit_type' => 'pcs',
        ]);
    }

    public function down(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->dropColumn(['cost', 'unit_type']);
        });
    }
};
