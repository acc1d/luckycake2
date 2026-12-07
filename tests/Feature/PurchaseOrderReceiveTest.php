<?php

namespace Tests\Feature;

use App\Models\Material;
use App\Models\PurchaseOrder;
use App\Models\Vendor;
use Illuminate\Foundation\Testing\RefreshDatabase;
use RuntimeException;
use Tests\TestCase;

class PurchaseOrderReceiveTest extends TestCase
{
    use RefreshDatabase;

    private function makePo(): array
    {
        $vendor = Vendor::create(['name' => 'PT Tepung Jaya']);
        $flour = Material::create(['reference' => 'M1', 'name' => 'Tepung', 'qty_on_hand' => 5]);
        $sugar = Material::create(['reference' => 'M2', 'name' => 'Gula', 'qty_on_hand' => 2]);

        $response = $this->postJson('/api/purchase-orders', [
            'vendor_id' => $vendor->id,
            'lines' => [
                ['material_id' => $flour->id, 'quantity' => 30, 'unit_price' => 10000],
                ['material_id' => $sugar->id, 'quantity' => 10, 'unit_price' => 12000],
            ],
        ])->assertCreated();

        return [$response->json('id'), $flour, $sugar];
    }

    private function confirm(int $id): void
    {
        $this->putJson("/api/purchase-orders/{$id}", ['state' => 'RFQ Sent'])->assertOk();
        $this->putJson("/api/purchase-orders/{$id}", ['state' => 'Purchase Order'])->assertOk();
    }

    public function test_confirm_order_sets_nothing_to_bill_and_not_received(): void
    {
        [$id] = $this->makePo();
        $this->confirm($id);

        $po = PurchaseOrder::find($id);
        $this->assertSame('Purchase Order', $po->state);
        $this->assertSame('Nothing to Bill', $po->billing_status);
        $this->assertSame('Not Received', $po->receipt_status);
    }

    public function test_receive_adds_stock_per_line_and_updates_statuses(): void
    {
        [$id, $flour, $sugar] = $this->makePo();
        $this->confirm($id);

        $this->postJson("/api/purchase-orders/{$id}/receive")
            ->assertOk()
            ->assertJsonPath('receipt_status', 'Fully Received')
            ->assertJsonPath('billing_status', 'Waiting Bills')
            ->assertJsonPath('receipt_date', now()->toDateString());

        $this->assertEquals(35, (float) $flour->fresh()->qty_on_hand);
        $this->assertEquals(12, (float) $sugar->fresh()->qty_on_hand);
    }

    public function test_receive_twice_is_rejected_and_stock_not_added_again(): void
    {
        [$id, $flour] = $this->makePo();
        $this->confirm($id);

        $this->postJson("/api/purchase-orders/{$id}/receive")->assertOk();
        $this->postJson("/api/purchase-orders/{$id}/receive")->assertStatus(422);

        $this->assertEquals(35, (float) $flour->fresh()->qty_on_hand);
    }

    public function test_receive_on_unconfirmed_rfq_is_rejected(): void
    {
        [$id, $flour] = $this->makePo();

        $this->postJson("/api/purchase-orders/{$id}/receive")->assertStatus(422);

        $this->assertEquals(5, (float) $flour->fresh()->qty_on_hand);
        $this->assertNull(PurchaseOrder::find($id)->receipt_status);
    }

    public function test_bill_cannot_be_created_before_receive_but_can_after(): void
    {
        [$id] = $this->makePo();
        $this->confirm($id);

        $this->postJson('/api/bills', ['purchase_order_id' => $id])->assertStatus(422);

        $this->postJson("/api/purchase-orders/{$id}/receive")->assertOk();

        $this->postJson('/api/bills', ['purchase_order_id' => $id])->assertCreated();
        $this->assertSame('Fully Billed', PurchaseOrder::find($id)->billing_status);
    }

    public function test_failure_during_receive_rolls_back_stock_and_status(): void
    {
        [$id, $flour, $sugar] = $this->makePo();
        $this->confirm($id);

        // Paksa gagal di akhir proses (setelah stok bertambah).
        PurchaseOrder::updating(function () {
            throw new RuntimeException('simulasi gagal');
        });

        try {
            $this->withoutExceptionHandling()->postJson("/api/purchase-orders/{$id}/receive");
            $this->fail('Seharusnya melempar exception.');
        } catch (RuntimeException) {
            // diharapkan
        }

        $this->assertEquals(5, (float) $flour->fresh()->qty_on_hand);
        $this->assertEquals(2, (float) $sugar->fresh()->qty_on_hand);
        $po = PurchaseOrder::find($id);
        $this->assertSame('Not Received', $po->receipt_status);
        $this->assertSame('Nothing to Bill', $po->billing_status);
    }
}
