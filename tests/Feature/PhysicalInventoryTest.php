<?php

namespace Tests\Feature;

use App\Models\Product;
use App\Models\StockMovement;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PhysicalInventoryTest extends TestCase
{
    use RefreshDatabase;

    private function inventoryUser(): User
    {
        return User::factory()->create(['role' => 'inventory']);
    }

    private function product(array $attributes = []): Product
    {
        return Product::create(array_merge([
            'name' => 'Portland Cement 40kg',
            'category' => 'Cement & Masonry',
            'unit_type' => 'bag',
            'price' => 245.00,
            'cost' => 147.00,
            'stock' => 10,
            'reorder_level' => 2,
            'is_active' => true,
        ], $attributes));
    }

    public function test_physical_inventory_page_lists_products_with_count_columns(): void
    {
        $product = $this->product();

        $response = $this->actingAs($this->inventoryUser())
            ->get(route('inventory.physical.index'));

        $response->assertOk()
            ->assertSee('Physical inventory')
            ->assertSee('Last Count Date')
            ->assertSee('Counted')
            ->assertSee('Difference')
            ->assertSee('Unit of Measure')
            ->assertSee('Apply all')
            ->assertSee($product->internal_reference)
            ->assertSee($product->name);
    }

    public function test_applying_a_row_count_updates_stock_and_records_a_movement(): void
    {
        $product = $this->product(['stock' => 10]);

        $response = $this->actingAs($this->inventoryUser())
            ->postJson(route('inventory.physical.apply', $product), ['counted' => 7]);

        $response->assertOk()
            ->assertJsonPath('product.on_hand', 7)
            ->assertJsonPath('product.difference', -3);

        $product->refresh();

        $this->assertSame(7.0, $product->stock);
        $this->assertNotNull($product->last_counted_at);
        $this->assertDatabaseHas('stock_movements', [
            'product_id' => $product->id,
            'type' => StockMovement::TYPE_PHYSICAL,
            'quantity_delta' => -3,
            'stock_before' => 10,
            'stock_after' => 7,
        ]);
    }

    public function test_apply_all_updates_each_counted_product_in_one_request(): void
    {
        $cement = $this->product(['name' => 'Cement', 'stock' => 10]);
        $nails = $this->product(['name' => 'Nails', 'unit_type' => 'kg', 'stock' => 5]);

        $response = $this->actingAs($this->inventoryUser())
            ->postJson(route('inventory.physical.apply-all'), [
                'counts' => [
                    ['product_id' => $cement->id, 'counted' => 12],
                    ['product_id' => $nails->id, 'counted' => 2],
                ],
            ]);

        $response->assertOk()
            ->assertJsonPath('applied', 2)
            ->assertJsonCount(2, 'products');

        $this->assertSame(12.0, $cement->fresh()->stock);
        $this->assertSame(2.0, $nails->fresh()->stock);
        $this->assertNotNull($cement->fresh()->last_counted_at);
        $this->assertSame(2, StockMovement::where('type', StockMovement::TYPE_PHYSICAL)->count());
    }

    public function test_apply_all_skips_products_that_no_longer_exist(): void
    {
        $product = $this->product(['stock' => 4]);

        $response = $this->actingAs($this->inventoryUser())
            ->postJson(route('inventory.physical.apply-all'), [
                'counts' => [
                    ['product_id' => $product->id, 'counted' => 6],
                    ['product_id' => 99999, 'counted' => 1],
                ],
            ]);

        $response->assertOk()
            ->assertJsonPath('applied', 1)
            ->assertJsonPath('skipped.0', 99999);

        $this->assertSame(6.0, $product->fresh()->stock);
    }

    public function test_history_returns_recorded_stock_movements(): void
    {
        $product = $this->product(['stock' => 4]);

        $this->actingAs($this->inventoryUser())
            ->postJson(route('inventory.physical.apply', $product), ['counted' => 9])
            ->assertOk();

        $this->actingAs($this->inventoryUser())
            ->getJson(route('inventory.physical.history', $product))
            ->assertOk()
            ->assertJsonPath('product.name', $product->name)
            ->assertJsonPath('movements.0.type', StockMovement::TYPE_PHYSICAL)
            ->assertJsonPath('movements.0.quantity_delta', 5)
            ->assertJsonPath('movements.0.stock_before', 4)
            ->assertJsonPath('movements.0.stock_after', 9);
    }

    public function test_physical_inventory_accepts_decimal_counts(): void
    {
        $product = $this->product(['stock' => 10]);

        $this->actingAs($this->inventoryUser())
            ->postJson(route('inventory.physical.apply', $product), ['counted' => 4.25])
            ->assertOk()
            ->assertJsonPath('product.on_hand', 4.25)
            ->assertJsonPath('product.difference', -5.75);

        $this->assertSame(4.25, $product->fresh()->stock);
        $this->assertDatabaseHas('stock_movements', [
            'product_id' => $product->id,
            'type' => StockMovement::TYPE_PHYSICAL,
            'quantity_delta' => -5.75,
        ]);
    }

    public function test_physical_inventory_rejects_counts_with_more_than_two_decimals(): void
    {
        $product = $this->product(['stock' => 10]);

        $this->actingAs($this->inventoryUser())
            ->postJson(route('inventory.physical.apply', $product), ['counted' => 4.255])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('counted');

        $this->assertSame(10.0, $product->fresh()->stock);
    }

    public function test_physical_inventory_requires_an_inventory_role(): void
    {
        $cashier = User::factory()->create(['role' => 'pos']);

        $this->actingAs($cashier)
            ->get(route('inventory.physical.index'))
            ->assertRedirect(route('dashboard'));
    }
}
