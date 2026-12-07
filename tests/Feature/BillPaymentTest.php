<?php

namespace Tests\Feature;

use App\Models\Bill;
use App\Models\Material;
use App\Models\PurchaseOrder;
use App\Models\Vendor;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class BillPaymentTest extends TestCase
{
    use RefreshDatabase;

    private ?Vendor $vendor = null;
    private ?Material $material = null;

    private function receivedPo(): int
    {
        $this->vendor ??= Vendor::create(['name' => 'PT Tagih']);
        $this->material ??= Material::create(['reference' => 'M', 'name' => 'M', 'qty_on_hand' => 0]);

        $id = $this->postJson('/api/purchase-orders', [
            'vendor_id' => $this->vendor->id,
            'lines' => [['material_id' => $this->material->id, 'quantity' => 10, 'unit_price' => 10000]],
        ])->assertCreated()->json('id');

        $this->putJson("/api/purchase-orders/{$id}", ['state' => 'RFQ Sent'])->assertOk();
        $this->putJson("/api/purchase-orders/{$id}", ['state' => 'Purchase Order'])->assertOk();
        $this->postJson("/api/purchase-orders/{$id}/receive")->assertOk();

        return $id;
    }

    public function test_bill_copies_vendor_and_totals_from_po_and_only_one_per_po(): void
    {
        $po = $this->receivedPo();

        $this->postJson('/api/bills', ['purchase_order_id' => $po])
            ->assertCreated()
            ->assertJsonPath('state', 'Draft')
            ->assertJsonPath('payment_state', 'Not Paid')
            ->assertJsonPath('vendor_id', $this->vendor->id)
            ->assertJsonPath('untaxed_amount', '100000.00')
            ->assertJsonPath('tax_amount', '11000.00')
            ->assertJsonPath('total_amount', '111000.00')
            ->assertJsonPath('amount_due', '111000.00');

        $this->assertSame('Fully Billed', PurchaseOrder::find($po)->billing_status);
        $this->postJson('/api/bills', ['purchase_order_id' => $po])->assertStatus(422);
        $this->assertSame(1, Bill::count());
    }

    public function test_deleting_draft_bill_returns_po_to_waiting_bills(): void
    {
        $po = $this->receivedPo();
        $bill = $this->postJson('/api/bills', ['purchase_order_id' => $po])->json('id');

        $this->deleteJson("/api/bills/{$bill}")->assertNoContent();

        $this->assertSame('Waiting Bills', PurchaseOrder::find($po)->billing_status);
        $this->postJson('/api/bills', ['purchase_order_id' => $po])->assertCreated();
    }

    public function test_post_generates_number_once_and_cannot_post_twice(): void
    {
        $bill = $this->postJson('/api/bills', ['purchase_order_id' => $this->receivedPo(), 'bill_date' => '2026-11-07'])->json('id');

        $this->postJson("/api/bills/{$bill}/post")->assertOk()->assertJsonPath('state', 'Posted')->assertJsonPath('reference', 'BILL/2026/11/0001');
        $this->postJson("/api/bills/{$bill}/post")->assertStatus(422);
        $this->putJson("/api/bills/{$bill}", ['bill_reference' => 'X'])->assertStatus(422);
        $this->deleteJson("/api/bills/{$bill}")->assertStatus(422);
    }

    public function test_numbers_stay_unique_when_posted_in_a_different_order_than_created(): void
    {
        // Regresi: dulu nomor berikutnya diambil dari Bill dengan id terbesar, bukan nomor terbesar.
        $ids = [];
        foreach (range(1, 3) as $i) {
            $ids[] = $this->postJson('/api/bills', ['purchase_order_id' => $this->receivedPo(), 'bill_date' => '2026-11-07'])->json('id');
        }

        $this->postJson("/api/bills/{$ids[2]}/post")->assertOk();
        $this->postJson("/api/bills/{$ids[0]}/post")->assertOk();
        $this->postJson("/api/bills/{$ids[1]}/post")->assertOk();

        $refs = Bill::orderBy('id')->pluck('reference')->all();
        $this->assertCount(3, array_unique($refs));
        $this->assertEqualsCanonicalizing(['BILL/2026/11/0001', 'BILL/2026/11/0002', 'BILL/2026/11/0003'], $refs);
    }

    public function test_numbering_restarts_each_month(): void
    {
        $a = $this->postJson('/api/bills', ['purchase_order_id' => $this->receivedPo(), 'bill_date' => '2026-11-07'])->json('id');
        $b = $this->postJson('/api/bills', ['purchase_order_id' => $this->receivedPo(), 'bill_date' => '2026-12-01'])->json('id');

        $this->postJson("/api/bills/{$a}/post")->assertJsonPath('reference', 'BILL/2026/11/0001');
        $this->postJson("/api/bills/{$b}/post")->assertJsonPath('reference', 'BILL/2026/12/0001');
    }

    public function test_payment_flow_and_validation(): void
    {
        $bill = $this->postJson('/api/bills', ['purchase_order_id' => $this->receivedPo()])->json('id');
        $payload = ['payment_journal' => 'Bank', 'payment_date' => '2026-11-10', 'payment_memo' => 'Lunas'];

        $this->postJson("/api/bills/{$bill}/payments", $payload)->assertStatus(422);   // belum Posted
        $this->postJson("/api/bills/{$bill}/post")->assertOk();
        $this->postJson("/api/bills/{$bill}/payments", [])->assertStatus(422)->assertJsonValidationErrors(['payment_journal', 'payment_date']);

        $this->postJson("/api/bills/{$bill}/payments", $payload)
            ->assertOk()
            ->assertJsonPath('payment_state', 'Paid')
            ->assertJsonPath('amount_due', '0.00')
            ->assertJsonPath('payment_journal', 'Bank')
            ->assertJsonPath('payment_date', '2026-11-10')
            ->assertJsonPath('payment_memo', 'Lunas');

        $this->postJson("/api/bills/{$bill}/payments", $payload)->assertStatus(422);   // tidak diproses dua kali
    }
}
