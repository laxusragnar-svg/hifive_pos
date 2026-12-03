<?php

namespace Tests\Feature;

use App\Models\Product;
use App\Models\RegisterSession;
use App\Models\Sale;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PosRegisterLandingTest extends TestCase
{
    use RefreshDatabase;

    private function posUser(): User
    {
        return User::factory()->create(['role' => 'pos']);
    }

    public function test_pos_landing_shows_register_card_when_closed(): void
    {
        $response = $this->actingAs($this->posUser())->get(route('pos.index'));

        $response->assertOk()
            ->assertSee('HiFive')
            ->assertSee('Open Register')
            ->assertSee('Opening balance')
            ->assertSee('Sold')
            ->assertSee('posSalesSparkline', false);
    }

    public function test_pos_landing_shows_continue_selling_when_register_open(): void
    {
        RegisterSession::create([
            'user_id' => $this->posUser()->id,
            'status' => 'open',
            'opening_cash' => 150.00,
            'opened_at' => now(),
        ]);

        $response = $this->actingAs($this->posUser())->get(route('pos.index'));

        $response->assertOk()
            ->assertSee('Continue Selling')
            ->assertSee('Opening balance');
    }

    public function test_register_close_expected_cash_includes_cash_and_online_sales(): void
    {
        $user = $this->posUser();
        $session = RegisterSession::create([
            'user_id' => $user->id,
            'status' => 'open',
            'opening_cash' => 100,
            'opened_at' => now()->subMinute(),
        ]);

        Sale::create([
            'invoice_number' => 'INV-CASH',
            'user_id' => $user->id,
            'customer_name' => 'Walk-in Customer',
            'subtotal' => 40,
            'discount' => 0,
            'total' => 40,
            'cash_amount' => 40,
            'change_amount' => 0,
            'payment_method' => 'cash',
        ]);

        Sale::create([
            'invoice_number' => 'INV-GCASH',
            'user_id' => $user->id,
            'customer_name' => 'Walk-in Customer',
            'subtotal' => 60,
            'discount' => 0,
            'total' => 60,
            'cash_amount' => 0,
            'change_amount' => 0,
            'payment_method' => 'gcash',
        ]);

        $response = $this->actingAs($user)->postJson(route('pos.register.close'), [
            'session_id' => $session->id,
            'counted_cash' => 200,
        ]);

        $response->assertCreated();
        $this->assertEquals(200, $response->json('expected_cash'));

        $session->refresh();
        $this->assertEquals(200, (float) $session->expected_cash);
        $this->assertEquals(100, (float) $session->total_sales);
        $this->assertSame(2, $session->order_count);
    }
}
