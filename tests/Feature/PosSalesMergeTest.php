<?php

namespace Tests\Feature;

use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PosSalesMergeTest extends TestCase
{
    use RefreshDatabase;

    private function user(string $role): User
    {
        return User::factory()->create(['role' => $role]);
    }

    private function product(string $name, int $stock = 5): Product
    {
        return Product::create([
            'name' => $name,
            'category' => 'General',
            'unit_type' => 'pcs',
            'price' => 100,
            'cost' => 60,
            'stock' => $stock,
            'reorder_level' => 2,
            'is_active' => true,
        ]);
    }

    public function test_pos_page_shows_the_pos_without_the_sales_report(): void
    {
        $this->product('Zinc Screws');
        $this->product('Alloy Bars');

        $response = $this->actingAs($this->user('pos'))
            ->get(route('pos.index'));

        $response->assertOk()
            ->assertSee('Point of Sale')
            ->assertDontSee('Payment methods')
            ->assertDontSee('All categories')
            ->assertDontSee('Category');
    }

    public function test_products_are_listed_in_ascending_internal_reference_order(): void
    {
        $first = $this->product('Zinc Screws');
        $second = $this->product('Alloy Bars');

        $this->actingAs($this->user('pos'))
            ->get(route('pos.index'))
            ->assertOk()
            ->assertSeeInOrder([$first->internal_reference, $second->internal_reference]);
    }

    public function test_sales_role_can_use_the_pos_page(): void
    {
        $this->actingAs($this->user('sales'))
            ->get(route('pos.index'))
            ->assertOk()
            ->assertSee('Point of Sale');
    }

    public function test_sales_page_is_separate_and_open_to_both_roles(): void
    {
        $this->product('Zinc Screws');

        foreach (['pos', 'sales'] as $role) {
            $this->actingAs($this->user($role))
                ->get(route('sales.index'))
                ->assertOk()
                ->assertSee('Payment methods')
                ->assertSee('Transactions');
        }
    }

    public function test_top_navigation_has_separate_pos_and_sales_links(): void
    {
        $response = $this->actingAs($this->user('pos'))
            ->get(route('dashboard'));

        $response->assertOk()
            ->assertSee('app-navbar', false)
            ->assertSee(route('pos.index'))
            ->assertSee(route('sales.index'))
            ->assertSee('Point of Sale')
            ->assertSee('Sales');
    }

    public function test_new_products_default_to_the_general_category_without_a_form_field(): void
    {
        $this->actingAs($this->user('inventory'))
            ->post(route('inventory.products.store'), [
                'name' => 'Masonry Nails',
                'unit_type' => 'kg',
                'price' => 80,
                'cost' => 50,
                'stock' => 4,
                'reorder_level' => 1,
                'is_active' => 1,
            ])
            ->assertRedirect();

        $this->assertDatabaseHas('products', [
            'name' => 'Masonry Nails',
            'category' => 'General',
        ]);
    }

    public function test_inventory_page_no_longer_shows_the_category_column(): void
    {
        $this->product('Zinc Screws');

        $this->actingAs($this->user('inventory'))
            ->get(route('inventory.index'))
            ->assertOk()
            ->assertSee('Internal Reference')
            ->assertDontSee('Category');
    }

    public function test_product_search_is_case_insensitive(): void
    {
        $this->product('Zinc Screws');
        $this->product('Alloy Bars');

        $this->actingAs($this->user('inventory'))
            ->get(route('inventory.index', ['q' => 'zInC sCrEwS']))
            ->assertOk()
            ->assertSee('Zinc Screws')
            ->assertDontSee('Alloy Bars');
    }

    public function test_product_search_matches_internal_reference_in_any_case(): void
    {
        $referenceProduct = $this->product('Zinc Screws');
        $this->product('Alloy Bars');

        $this->actingAs($this->user('inventory'))
            ->get(route('inventory.index', ['q' => strtolower($referenceProduct->internal_reference)]))
            ->assertOk()
            ->assertSee('Zinc Screws')
            ->assertDontSee('Alloy Bars');
    }

    public function test_pos_checkout_accepts_decimal_quantities(): void
    {
        $product = $this->product('Zinc Screws', 5);
        $product->update(['unit_type' => 'kg']);

        $this->actingAs($this->user('pos'))
            ->postJson(route('pos.checkout'), [
                'items' => [['id' => $product->id, 'quantity' => 1.25]],
                'customer_name' => 'Walk-in Customer',
                'discount' => 0,
                'payment_method' => 'cash',
                'cash_amount' => 1000,
            ])
            ->assertCreated()
            ->assertJsonPath('sale.items.0.quantity', 1.25);

        $this->assertSame(3.75, $product->fresh()->stock);
        $this->assertDatabaseHas('sale_items', [
            'product_id' => $product->id,
            'quantity' => 1.25,
        ]);
        $this->assertDatabaseHas('stock_movements', [
            'product_id' => $product->id,
            'type' => 'sale',
            'quantity_delta' => -1.25,
            'stock_after' => 3.75,
        ]);
    }

    public function test_pos_checkout_rejects_quantities_with_more_than_two_decimals(): void
    {
        $product = $this->product('Zinc Screws', 5);

        $this->actingAs($this->user('pos'))
            ->postJson(route('pos.checkout'), [
                'items' => [['id' => $product->id, 'quantity' => 0.255]],
                'payment_method' => 'cash',
                'cash_amount' => 1000,
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('items.0.quantity');

        $this->assertSame(5.0, $product->fresh()->stock);
    }
}
