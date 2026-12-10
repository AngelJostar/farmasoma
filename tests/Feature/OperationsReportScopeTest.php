<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\Provider;
use App\Models\PurchaseOrder;
use App\Models\SupplyOrder;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class OperationsReportScopeTest extends TestCase
{
    use RefreshDatabase;

    public function test_buyer_provider_exports_only_include_their_own_providers(): void
    {
        $buyer = $this->user('buyer');
        $this->provider($buyer, 'ProviderAllowed');
        $this->provider($this->user('buyer'), 'ProviderPrivate');

        foreach (['providers', 'providers-excel'] as $type) {
            $response = $this->actingAs($buyer)->get(route('reports.download', $type))->assertOk();
            $this->assertStringContainsString('ProviderAllowed', $response->streamedContent());
            $this->assertStringNotContainsString('ProviderPrivate', $response->streamedContent());
        }
    }

    public function test_finance_provider_permission_retains_the_full_directory_export(): void
    {
        $user = $this->user('administrative_assistant', ['menu_permissions' => ['finance.providers']]);
        $this->provider($this->user('buyer'), 'FirstProvider');
        $this->provider($this->user('buyer'), 'SecondProvider');

        $response = $this->actingAs($user)->get(route('reports.download', 'providers'))->assertOk();
        $this->assertStringContainsString('FirstProvider', $response->streamedContent());
        $this->assertStringContainsString('SecondProvider', $response->streamedContent());
    }

    public function test_inventory_exports_apply_company_and_warehouse_assignments(): void
    {
        $company = Company::create(['name' => 'AssignedCompany']);
        $other = Company::create(['name' => 'OtherCompany']);
        $user = $this->user('inventory', ['companies' => [['name' => $company->name, 'warehouses' => ['AllowedWarehouse']]]]);

        foreach (['pending' => 'inventory-paid', 'completed' => 'inventory-history'] as $status => $type) {
            $allowed = $this->order($company, 'AllowedWarehouse', $status);
            $wrongWarehouse = $this->order($company, 'OtherWarehouse', $status);
            $wrongCompany = $this->order($other, 'AllowedWarehouse', $status);
            $response = $this->actingAs($user)->get(route('reports.download', $type))->assertOk();
            $this->assertStringContainsString($allowed->folio, $response->streamedContent());
            $this->assertStringNotContainsString($wrongWarehouse->folio, $response->streamedContent());
            $this->assertStringNotContainsString($wrongCompany->folio, $response->streamedContent());
        }
    }

    public function test_inventory_without_company_assignments_cannot_export_any_orders(): void
    {
        $order = $this->order(Company::create(['name' => 'UnassignedCompany']));
        $user = $this->user('inventory', ['companies' => []]);

        $response = $this->actingAs($user)->get(route('reports.download', 'inventory-paid'))->assertOk();
        $this->assertStringNotContainsString($order->folio, $response->streamedContent());
        $this->get(route('inventory.orders.print', $order))->assertForbidden();
    }

    public function test_inventory_cannot_read_or_receive_orders_outside_its_assignments(): void
    {
        $company = Company::create(['name' => 'AssignedCompany']);
        $user = $this->user('inventory', ['companies' => [['name' => $company->name, 'warehouses' => ['AllowedWarehouse']]]]);
        $wrongWarehouse = $this->order($company, 'OtherWarehouse');
        $wrongCompany = $this->order(Company::create(['name' => 'OtherCompany']));

        foreach ([$wrongWarehouse, $wrongCompany] as $order) {
            $this->actingAs($user)->get(route('inventory.orders.print', $order))->assertForbidden();
            $this->get(route('inventory.orders.receipt', $order))->assertForbidden();
            $this->post(route('inventory.orders.receipt.store', $order), [])->assertForbidden();
            $this->assertSame('pending', $order->fresh()->receipt_status);
        }
        $this->assertDatabaseCount('purchase_order_receipts', 0);
    }

    public function test_inventory_can_read_and_receive_an_assigned_order(): void
    {
        Storage::fake('local');
        $company = Company::create(['name' => 'AssignedCompany']);
        $user = $this->user('inventory', ['companies' => [['name' => $company->name, 'warehouses' => ['AllowedWarehouse']]]]);
        $order = $this->order($company, 'AllowedWarehouse');
        $item = $order->items()->create(['article' => 'Test item', 'quantity' => 2, 'unit_price' => 10, 'line_total' => 20]);

        $this->actingAs($user)->get(route('inventory.orders.print', $order))->assertOk();
        $this->get(route('inventory.orders.receipt', $order))->assertOk();
        $this->post(route('inventory.orders.receipt.store', $order), [
            'receipt_file' => UploadedFile::fake()->create('receipt.pdf', 1, 'application/pdf'),
            'invoice_number' => 'TEST-INVOICE',
            'received_on' => '2026-12-10',
            'items' => [['purchase_order_item_id' => $item->id, 'received_quantity' => 2]],
        ])->assertRedirect(route('inventory.orders.index'))->assertSessionHasNoErrors();
        $this->assertSame('completed', $order->fresh()->receipt_status);
    }

    public function test_inventory_payment_receipt_access_uses_the_same_assignment_scope(): void
    {
        Storage::fake('local');
        Storage::disk('local')->put('payments/test.pdf', 'test-payment');
        $company = Company::create(['name' => 'AssignedCompany']);
        $user = $this->user('inventory', ['companies' => [['name' => $company->name, 'warehouses' => ['AllowedWarehouse']]]]);
        $allowed = $this->order($company, 'AllowedWarehouse');
        $other = $this->order(Company::create(['name' => 'OtherCompany']));
        foreach ([$allowed, $other] as $order) {
            $order->payment()->create(['paid_by' => $user->id, 'file_path' => 'payments/test.pdf', 'original_name' => 'test.pdf', 'paid_on' => '2026-12-10']);
        }

        $this->actingAs($user)->get(route('inventory.orders.payment-receipt', $allowed))->assertOk()->assertDownload('test.pdf');
        $this->get(route('inventory.orders.payment-receipt', $other))->assertForbidden();

        $mixed = $this->user('inventory', ['companies' => $user->companies, 'menu_permissions' => ['inventory.orders.paid', 'finance.providers']]);
        $this->actingAs($mixed)->get(route('inventory.orders.payment-receipt', $other))->assertForbidden();

        $finance = $this->user('finance');
        $this->actingAs($finance)->get(route('finance.orders.payment-receipt', $other))->assertOk()->assertDownload('test.pdf');
    }

    public function test_unrelated_finance_permissions_do_not_expand_supply_exports(): void
    {
        $user = $this->user('buyer', ['menu_permissions' => ['procurement.supply.pending', 'finance.providers']]);
        $company = Company::create(['name' => 'SupplyCompany']);
        $allowed = $this->supply($user, $company, 'sent');
        $other = $this->supply($this->user('buyer'), $company, 'sent');
        $history = $this->supply($user, $company, 'delivered');

        foreach (['supply-orders', 'supply-orders-excel'] as $type) {
            $response = $this->actingAs($user)->get(route('reports.download', $type))->assertOk();
            $this->assertStringContainsString($allowed->folio, $response->streamedContent());
            $this->assertStringNotContainsString($other->folio, $response->streamedContent());
            $this->assertStringNotContainsString($history->folio, $response->streamedContent());
        }
    }

    public function test_inventory_supply_export_only_includes_its_active_states(): void
    {
        $user = $this->user('inventory');
        $buyer = $this->user('buyer');
        $company = Company::create(['name' => 'SupplyCompany']);
        $approved = $this->supply($buyer, $company, 'approved');
        $remitted = $this->supply($buyer, $company, 'remitted');
        $sent = $this->supply($buyer, $company, 'sent');
        $delivered = $this->supply($buyer, $company, 'delivered');

        $response = $this->actingAs($user)->get(route('reports.download', 'supply-orders'))->assertOk();
        $this->assertStringContainsString($approved->folio, $response->streamedContent());
        $this->assertStringContainsString($remitted->folio, $response->streamedContent());
        $this->assertStringNotContainsString($sent->folio, $response->streamedContent());
        $this->assertStringNotContainsString($delivered->folio, $response->streamedContent());
    }

    public function test_finance_retains_global_inventory_exports(): void
    {
        $order = $this->order(Company::create(['name' => 'AnyCompany']));
        $response = $this->actingAs($this->user('finance'))->get(route('reports.download', 'inventory-paid'))->assertOk();
        $this->assertStringContainsString($order->folio, $response->streamedContent());
    }

    private function user(string $role, array $attributes = []): User
    {
        return User::factory()->create(['role' => $role, 'active' => true, ...$attributes]);
    }

    private function provider(User $buyer, string $name): Provider
    {
        return Provider::create([
            'buyer_id' => $buyer->id, 'business_name' => $name, 'rfc' => 'TEST'.$buyer->id,
            'business_line' => 'Test', 'bank' => 'Test bank', 'account_number' => '12345', 'clabe' => '000000000000000000',
        ]);
    }

    private function order(Company $company, string $warehouse = 'DefaultWarehouse', string $receiptStatus = 'pending'): PurchaseOrder
    {
        $buyer = $this->user('buyer');
        $provider = $this->provider($buyer, 'OrderProvider'.$buyer->id);

        return PurchaseOrder::create([
            'folio' => 'OC-TEST-'.$buyer->id, 'buyer_id' => $buyer->id, 'company_id' => $company->id,
            'warehouse' => $warehouse, 'provider_id' => $provider->id, 'created_on' => '2026-12-10',
            'due_date' => '2026-12-11', 'delivery_date' => '2026-12-11', 'status' => 'paid',
            'receipt_status' => $receiptStatus, 'total' => 20,
        ]);
    }

    private function supply(User $user, Company $company, string $status): SupplyOrder
    {
        return SupplyOrder::create([
            'folio' => 'OS-TEST-'.(SupplyOrder::count() + 1), 'requester_id' => $user->id,
            'company_id' => $company->id, 'created_on' => '2026-12-10', 'status' => $status, 'total' => 10,
        ]);
    }
}
