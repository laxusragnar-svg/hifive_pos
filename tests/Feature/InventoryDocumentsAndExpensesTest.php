<?php

namespace Tests\Feature;

use App\Models\Expense;
use App\Models\InventoryDocument;
use App\Models\Product;
use App\Models\StockMovement;
use App\Models\Supplier;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class InventoryDocumentsAndExpensesTest extends TestCase
{
    use RefreshDatabase;

    private function inventoryUser(): User
    {
        return User::factory()->create(['role' => 'inventory']);
    }

    private function salesUser(): User
    {
        return User::factory()->create(['role' => 'sales']);
    }

    private function product(array $attributes = []): Product
    {
        return Product::create(array_merge([
            'name' => 'Portland Cement 40kg',
            'category' => 'General',
            'unit_type' => 'bag',
            'price' => 245.00,
            'cost' => 147.00,
            'stock' => 10,
            'reorder_level' => 2,
            'is_active' => true,
        ], $attributes));
    }

    private function receiptPayload(Product $product, array $overrides = []): array
    {
        return array_merge([
            'partner_name' => 'Acme Supply',
            'operation_type' => 'Receipts',
            'scheduled_date' => today()->toDateString(),
            'source_document' => 'PO-100',
            'items' => [[
                'product_id' => $product->id,
                'description' => 'Cement delivery',
                'demand' => '5.25',
                'unit_type' => 'bag',
            ]],
        ], $overrides);
    }

    public function test_receipt_page_shows_odoo_workflow_and_live_search_markup(): void
    {
        $response = $this->actingAs($this->inventoryUser())
            ->get(route('inventory.receipts.create'));

        $response->assertOk();
        $response->assertSee('Inventory Receipt');
        $response->assertSee('Receive From');
        $response->assertSee('Mark as To Do');
        $response->assertSee('Validate');
        $response->assertSee('Cancel');
        $response->assertSee('Add a Product');
    }

    public function test_receipt_can_be_marked_ready_validated_and_updates_stock(): void
    {
        $user = $this->inventoryUser();
        $product = $this->product(['stock' => 10]);

        $response = $this->actingAs($user)
            ->post(route('inventory.receipts.store'), array_merge($this->receiptPayload($product), ['action' => 'ready']));

        $response->assertRedirect();
        $document = InventoryDocument::firstOrFail();
        $this->assertSame(InventoryDocument::STATUS_READY, $document->status);
        $this->assertSame('Acme Supply', $document->partner_name);
        $this->assertNotNull($document->supplier_id);

        $response = $this->actingAs($user)
            ->put(route('inventory.receipts.update', $document), array_merge($this->receiptPayload($product), ['action' => 'validate']));

        $response->assertRedirect(route('inventory.receipts.show', $document));
        $product->refresh();
        $document->refresh();

        $this->assertSame(InventoryDocument::STATUS_DONE, $document->status);
        $this->assertSame(15.25, (float) $product->stock);
        $this->assertDatabaseHas('stock_movements', [
            'product_id' => $product->id,
            'type' => StockMovement::TYPE_RECEIPT,
            'stock_before' => 10,
            'stock_after' => 15.25,
            'reference' => $document->reference,
        ]);
    }

    public function test_receipt_supplier_name_is_reused_case_insensitively(): void
    {
        $user = $this->inventoryUser();
        $product = $this->product();

        $this->actingAs($user)->post(route('inventory.receipts.store'), array_merge($this->receiptPayload($product), [
            'partner_name' => 'Acme Supply',
            'action' => 'save',
        ]));

        $this->actingAs($user)->post(route('inventory.receipts.store'), array_merge($this->receiptPayload($product), [
            'partner_name' => 'acme supply',
            'action' => 'save',
        ]));

        $this->assertSame(1, Supplier::count());
    }

    public function test_delivery_validates_stock_deduction_and_blocks_shortage(): void
    {
        $user = $this->inventoryUser();
        $product = $this->product(['stock' => 3]);

        $response = $this->actingAs($user)
            ->post(route('inventory.deliveries.store'), [
                'partner_name' => 'Walk-in Customer',
                'operation_type' => 'Delivery Orders',
                'scheduled_date' => today()->toDateString(),
                'source_document' => 'SO-1',
                'items' => [[
                    'product_id' => $product->id,
                    'description' => 'Cement',
                    'demand' => '2.50',
                    'unit_type' => 'bag',
                ]],
                'action' => 'validate',
            ]);

        $response->assertRedirect();
        $product->refresh();
        $this->assertSame(0.5, (float) $product->stock);
        $this->assertDatabaseHas('stock_movements', [
            'product_id' => $product->id,
            'type' => StockMovement::TYPE_DELIVERY,
            'stock_before' => 3,
            'stock_after' => 0.5,
        ]);

        $beforeMovementCount = StockMovement::count();
        $beforeStock = (float) $product->stock;

        $response = $this->actingAs($user)
            ->post(route('inventory.deliveries.store'), [
                'partner_name' => 'Walk-in Customer',
                'operation_type' => 'Delivery Orders',
                'scheduled_date' => today()->toDateString(),
                'items' => [[
                    'product_id' => $product->id,
                    'description' => 'Cement',
                    'demand' => '5.00',
                    'unit_type' => 'bag',
                ]],
                'action' => 'validate',
            ]);

        $response->assertSessionHasErrors('items');
        $product->refresh();
        $this->assertSame($beforeStock, (float) $product->stock);
        $this->assertSame($beforeMovementCount, StockMovement::count());
    }

    public function test_cancelled_receipt_cannot_be_edited_and_done_cannot_be_cancelled(): void
    {
        $user = $this->inventoryUser();
        $product = $this->product();

        $this->actingAs($user)->post(route('inventory.receipts.store'), array_merge($this->receiptPayload($product), [
            'action' => 'save',
        ]));
        $document = InventoryDocument::firstOrFail();

        $this->actingAs($user)->put(route('inventory.receipts.update', $document), ['action' => 'cancel'])
            ->assertRedirect(route('inventory.receipts.show', $document));
        $document->refresh();
        $this->assertSame(InventoryDocument::STATUS_CANCELLED, $document->status);

        $this->actingAs($user)->put(route('inventory.receipts.update', $document), array_merge($this->receiptPayload($product), [
            'action' => 'validate',
        ]))->assertSessionHasErrors('document');
    }

    public function test_done_receipt_cannot_be_cancelled(): void
    {
        $user = $this->inventoryUser();
        $product = $this->product();

        $this->actingAs($user)->post(route('inventory.receipts.store'), array_merge($this->receiptPayload($product), [
            'action' => 'validate',
        ]));
        $document = InventoryDocument::firstOrFail();

        $this->actingAs($user)->put(route('inventory.receipts.update', $document), ['action' => 'cancel'])
            ->assertRedirect(route('inventory.receipts.show', $document));

        $document->refresh();
        $this->assertSame(InventoryDocument::STATUS_DONE, $document->status);
    }

    public function test_expenses_page_summarizes_and_filters_by_category_and_date(): void
    {
        $user = $this->inventoryUser();
        Expense::create([
            'date' => today()->toDateString(),
            'category' => Expense::CATEGORY_PURCHASES,
            'item' => 'Coco Lumber',
            'amount' => 1500.00,
            'reference' => 'RCPT-00001',
            'user_id' => $user->id,
        ]);
        Expense::create([
            'date' => today()->subDays(40)->toDateString(),
            'category' => Expense::CATEGORY_MISCELLANEOUS,
            'item' => 'Tubil / fuel',
            'amount' => 350.50,
            'user_id' => $user->id,
        ]);

        $response = $this->actingAs($user)->get(route('expenses.index', [
            'from' => today()->startOfMonth()->toDateString(),
            'to' => today()->toDateString(),
            'category' => 'purchases',
        ]));

        $response->assertOk();
        $response->assertSee('Coco Lumber');
        $response->assertSee('Total Purchases');
        $response->assertSee('1,500.00');
    }

    public function test_expense_can_be_created_linked_to_receipt_and_deleted(): void
    {
        $user = $this->inventoryUser();
        $product = $this->product();
        $this->actingAs($user)->post(route('inventory.receipts.store'), array_merge($this->receiptPayload($product), [
            'action' => 'validate',
        ]));
        $receipt = InventoryDocument::firstOrFail();

        $response = $this->actingAs($user)->post(route('expenses.store'), [
            'date' => today()->toDateString(),
            'category' => 'purchases',
            'item' => 'BME plywood',
            'amount' => '2450.75',
            'reference' => 'Acme Supply',
            'inventory_document_id' => $receipt->id,
            'notes' => 'Stock purchase',
        ]);

        $response->assertRedirect();
        $expense = Expense::firstOrFail();
        $this->assertSame($receipt->id, $expense->inventory_document_id);
        $this->assertSame('BME plywood', $expense->item);

        $this->actingAs($user)->delete(route('expenses.destroy', $expense))
            ->assertRedirect();
        $this->assertDatabaseMissing('expenses', ['id' => $expense->id]);
    }

    public function test_sales_role_can_open_expenses_and_item_suggestions_are_present(): void
    {
        $user = $this->salesUser();
        Expense::create([
            'date' => today()->toDateString(),
            'category' => Expense::CATEGORY_MISCELLANEOUS,
            'item' => 'Elf Diesel',
            'amount' => 500.00,
            'user_id' => $user->id,
        ]);

        $response = $this->actingAs($user)->get(route('expenses.index'));

        $response->assertOk();
        $response->assertSee('Elf Diesel');
        $response->assertSee('value="Elf Diesel"', false);
    }

    public function test_inventory_page_has_live_search_form_attribute(): void
    {
        $response = $this->actingAs($this->inventoryUser())->get(route('inventory.index'));

        $response->assertOk();
        $response->assertSee('data-live-search', false);
    }
}
