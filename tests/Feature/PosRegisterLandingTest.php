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
}
