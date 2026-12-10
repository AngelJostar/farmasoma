<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\SupplyOrder;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SupplyOrderPinThrottleTest extends TestCase
{
    use RefreshDatabase;

    public function test_repeated_wrong_pins_are_limited_and_a_correct_pin_works_after_expiry(): void
    {
        $order = $this->order('receipt-one');
        $url = route('supply-orders.digital.receive', $order->remission_token);

        for ($attempt = 0; $attempt < 5; $attempt++) {
            $this->postJson($url, ['receiving_pin' => '0000'])->assertUnprocessable();
        }

        $this->postJson($url, ['receiving_pin' => '1234'])->assertStatus(429)->assertHeader('Retry-After');
        $this->assertSame('remitted', $order->fresh()->status);
        $this->assertDatabaseCount('audit_logs', 0);

        $this->travel(61)->seconds();
        $this->postJson($url, ['receiving_pin' => '1234'])->assertRedirect(route('supply-orders.digital.show', $order->remission_token));
        $this->assertSame('delivered', $order->fresh()->status);
        $this->assertDatabaseCount('audit_logs', 1);
    }

    public function test_changing_ip_cannot_bypass_the_token_limit_and_other_tokens_remain_available(): void
    {
        $order = $this->order('receipt-target');
        $url = route('supply-orders.digital.receive', $order->remission_token);

        for ($attempt = 1; $attempt <= 5; $attempt++) {
            $this->withServerVariables(['REMOTE_ADDR' => '192.0.2.'.$attempt])
                ->postJson($url, ['receiving_pin' => '0000'])->assertUnprocessable();
        }

        $this->withServerVariables(['REMOTE_ADDR' => '192.0.2.99'])
            ->postJson($url, ['receiving_pin' => '1234'])->assertStatus(429);

        $other = $this->order('receipt-other');
        $this->postJson(route('supply-orders.digital.receive', $other->remission_token), ['receiving_pin' => '1234'])
            ->assertRedirect(route('supply-orders.digital.show', $other->remission_token));
        $this->assertSame('remitted', $order->fresh()->status);
        $this->assertSame('delivered', $other->fresh()->status);
    }

    public function test_rotating_tokens_cannot_bypass_the_ip_limit(): void
    {
        $this->withServerVariables(['REMOTE_ADDR' => '192.0.2.100']);

        for ($attempt = 1; $attempt <= 20; $attempt++) {
            $order = $this->order('receipt-'.$attempt);
            $this->postJson(route('supply-orders.digital.receive', $order->remission_token), ['receiving_pin' => '0000'])
                ->assertUnprocessable();
        }

        $last = $this->order('receipt-last');
        $this->postJson(route('supply-orders.digital.receive', $last->remission_token), ['receiving_pin' => '1234'])
            ->assertStatus(429);
        $this->assertSame('remitted', $last->fresh()->status);
        $this->assertDatabaseCount('audit_logs', 0);
    }

    private function order(string $token): SupplyOrder
    {
        $user = User::first() ?? User::factory()->create(['role' => 'buyer', 'active' => true]);
        $company = Company::firstOrCreate(['name' => 'PIN test company']);

        return SupplyOrder::create([
            'folio' => 'OS-'.$token, 'requester_id' => $user->id, 'company_id' => $company->id,
            'created_on' => '2026-12-10', 'status' => 'remitted', 'total' => 10,
            'remission_token' => $token, 'receiving_pin' => '1234', 'warehouse_to' => 'Test warehouse',
        ]);
    }
}
