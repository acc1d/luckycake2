<?php

namespace Tests\Feature;

use App\Models\Material;
use App\Models\PurchaseOrder;
use App\Models\Vendor;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PurchaseOrderTaxAndReceiveEdgeTest extends TestCase
{
    use RefreshDatabase;

    private function po(array $lines): int
    {
        $vendor = Vendor::create(['name' => 'PT Uji']);
        foreach ($lines as &$line) {
            $line['material_id'] = $line['material']->id;
            unset($line['material']);
        }

        return $this->postJson('/api/purchase-orders', ['vendor_id' => $vendor->id, 'lines' => $lines])->assertCreated()->json('id');
    }

    private function confirm(int $id): void
    {
        $this->putJson("/api/purchase-orders/{$id}", ['state' => 'RFQ Sent'])->assertOk();
        $this->putJson("/api/purchase-orders/{$id}", ['state' => 'Purchase Order'])->assertOk();
    }

    public function test_totals_use_subtotal_times_11_12_times_12_percent(): void
    {
        $a = Material::create(['reference' => 'A', 'name' => 'A']);
        $b = Material::create(['reference' => 'B', 'name' => 'B']);

        $id = $this->po([
            ['material' => $a, 'quantity' => 20, 'unit_price' => 14000],            // 280000, kena pajak (default)
            ['material' => $b, 'quantity' => 2.5, 'unit_price' => 10000, 'tax' => null], // 25000, tanpa pajak
        ]);

        $this->getJson("/api/purchase-orders/{$id}")
            ->assertOk()
            ->assertJsonPath('untaxed_amount', '305000.00')
            ->assertJsonPath('tax_amount', '30800.00')   // 280000 x 11/12 x 12%
            ->assertJsonPath('total_amount', '335800.00')
            ->assertJsonPath('lines.0.subtotal', '280000.00')
            ->assertJsonPath('lines.1.tax', null);

        $po = PurchaseOrder::find($id);
        $this->assertSame('30800.00', $po->tax_amount);
    }

    public function test_half_cent_tax_is_rounded_up_without_float_error(): void
    {
        $a = Material::create(['reference' => 'A', 'name' => 'A']);
        $id = $this->po([['material' => $a, 'quantity' => 1, 'unit_price' => 1.50]]); // 1.50 x 11% = 0.165

        $this->getJson("/api/purchase-orders/{$id}")->assertJsonPath('tax_amount', '0.17')->assertJsonPath('total_amount', '1.67');
    }

    public function test_confirmed_po_cannot_be_edited_or_deleted(): void
    {
        $a = Material::create(['reference' => 'A', 'name' => 'A']);
        $id = $this->po([['material' => $a, 'quantity' => 1, 'unit_price' => 100]]);
        $this->confirm($id);

        $po = PurchaseOrder::find($id);
        $this->assertNotNull($po->confirmation_date);
        $this->putJson("/api/purchase-orders/{$id}", ['vendor_reference' => 'X'])->assertStatus(422);
        $this->deleteJson("/api/purchase-orders/{$id}")->assertStatus(422);
    }

    public function test_receive_with_same_material_on_two_lines_adds_both(): void
    {
        $a = Material::create(['reference' => 'A', 'name' => 'A', 'qty_on_hand' => 1]);
        $id = $this->po([
            ['material' => $a, 'quantity' => 4, 'unit_price' => 100],
            ['material' => $a, 'quantity' => 6, 'unit_price' => 100],
        ]);
        $this->confirm($id);
        $this->postJson("/api/purchase-orders/{$id}/receive")->assertOk();

        $this->assertEquals(11, (float) $a->fresh()->qty_on_hand);
    }

    public function test_receive_skips_stock_for_material_that_does_not_track_inventory(): void
    {
        $tracked = Material::create(['reference' => 'A', 'name' => 'A', 'qty_on_hand' => 1]);
        $service = Material::create(['reference' => 'B', 'name' => 'B', 'qty_on_hand' => 0, 'track_inventory' => false]);
        $id = $this->po([
            ['material' => $tracked, 'quantity' => 4, 'unit_price' => 100],
            ['material' => $service, 'quantity' => 9, 'unit_price' => 100],
        ]);
        $this->confirm($id);

        $this->postJson("/api/purchase-orders/{$id}/receive")->assertOk()->assertJsonPath('receipt_status', 'Fully Received');

        $this->assertEquals(5, (float) $tracked->fresh()->qty_on_hand);
        $this->assertEquals(0, (float) $service->fresh()->qty_on_hand);
    }

    public function test_receive_response_contains_latest_po_with_lines(): void
    {
        $a = Material::create(['reference' => 'A', 'name' => 'A']);
        $id = $this->po([['material' => $a, 'quantity' => 1, 'unit_price' => 100]]);
        $this->confirm($id);

        $this->postJson("/api/purchase-orders/{$id}/receive")
            ->assertOk()
            ->assertJsonPath('id', $id)
            ->assertJsonPath('state', 'Purchase Order')
            ->assertJsonCount(1, 'lines');
    }
}
