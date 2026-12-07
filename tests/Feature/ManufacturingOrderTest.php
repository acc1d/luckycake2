<?php

namespace Tests\Feature;

use App\Models\Bom;
use App\Models\ManufacturingOrder;
use App\Models\Material;
use App\Models\Product;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ManufacturingOrderTest extends TestCase
{
    use RefreshDatabase;

    private function setupMo(float $flourStock = 10, float $qty = 10): array
    {
        $product = Product::create(['reference' => 'FG-1', 'name' => 'Cake', 'qty_on_hand' => 100]);
        $flour = Material::create(['reference' => 'RM-1', 'name' => 'Tepung', 'unit' => 'kg', 'qty_on_hand' => $flourStock]);
        $egg = Material::create(['reference' => 'RM-2', 'name' => 'Telur', 'unit' => 'pcs', 'qty_on_hand' => 50]);
        $bom = Bom::create(['reference' => 'BOM/T1', 'product_id' => $product->id, 'quantity' => 1]);
        $bom->lines()->create(['material_id' => $flour->id, 'quantity' => 0.3]);
        $bom->lines()->create(['material_id' => $egg->id, 'quantity' => 1]);

        $id = $this->postJson('/api/manufacturing-orders', [
            'product_id' => $product->id, 'bom_id' => $bom->id, 'quantity_to_produce' => $qty,
        ])->assertCreated()->assertJsonPath('state', 'Draft')->json('id');

        return [$id, $product, $flour, $egg, $bom];
    }

    private function advance(int $id, string $state)
    {
        return $this->putJson("/api/manufacturing-orders/{$id}", ['state' => $state]);
    }

    public function test_stock_only_changes_when_done(): void
    {
        [$id, $product, $flour, $egg] = $this->setupMo();

        $this->advance($id, 'Confirmed')->assertOk();
        $this->advance($id, 'In Progress')->assertOk();
        $this->assertEquals(10, (float) $flour->fresh()->qty_on_hand);
        $this->assertEquals(100, (float) $product->fresh()->qty_on_hand);

        $this->advance($id, 'Done')->assertOk()->assertJsonPath('state', 'Done');

        $this->assertEquals(7, (float) $flour->fresh()->qty_on_hand);   // 10 - 0.3 x 10
        $this->assertEquals(40, (float) $egg->fresh()->qty_on_hand);    // 50 - 1 x 10
        $this->assertEquals(110, (float) $product->fresh()->qty_on_hand);
    }

    public function test_done_sent_twice_does_not_process_twice(): void
    {
        [$id, $product, $flour] = $this->setupMo();
        $this->advance($id, 'Confirmed');
        $this->advance($id, 'In Progress');
        $this->advance($id, 'Done')->assertOk();

        $this->advance($id, 'Done')->assertStatus(422);

        $this->assertEquals(7, (float) $flour->fresh()->qty_on_hand);
        $this->assertEquals(110, (float) $product->fresh()->qty_on_hand);
    }

    public function test_cannot_skip_or_go_backwards(): void
    {
        [$id, , $flour] = $this->setupMo();

        $this->advance($id, 'Done')->assertStatus(422);
        $this->advance($id, 'In Progress')->assertStatus(422);
        $this->assertSame('Draft', ManufacturingOrder::find($id)->state);
        $this->assertEquals(10, (float) $flour->fresh()->qty_on_hand);

        $this->advance($id, 'Confirmed')->assertOk();
        $this->advance($id, 'Draft')->assertStatus(422);
    }

    public function test_insufficient_material_rejects_done_and_changes_nothing(): void
    {
        [$id, $product, $flour, $egg] = $this->setupMo(flourStock: 1, qty: 10); // butuh 3 kg, stok 1
        $this->advance($id, 'Confirmed');
        $this->advance($id, 'In Progress');

        $this->advance($id, 'Done')->assertStatus(422)->assertJsonValidationErrors('state');

        $this->assertSame('In Progress', ManufacturingOrder::find($id)->state);
        $this->assertEquals(1, (float) $flour->fresh()->qty_on_hand);
        $this->assertEquals(50, (float) $egg->fresh()->qty_on_hand);
        $this->assertEquals(100, (float) $product->fresh()->qty_on_hand);
    }

    public function test_bom_quantity_scales_requirement(): void
    {
        [$id, $product, $flour, , $bom] = $this->setupMo();
        $bom->update(['quantity' => 2]); // resep berlaku untuk 2 produk
        $this->advance($id, 'Confirmed');
        $this->advance($id, 'In Progress');
        $this->advance($id, 'Done')->assertOk();

        $this->assertEquals(8.5, (float) $flour->fresh()->qty_on_hand); // 10 - 0.3 x (10/2)
    }

    public function test_same_material_on_two_bom_lines_is_consumed_once_for_total(): void
    {
        $product = Product::create(['reference' => 'FG-2', 'name' => 'Roti', 'qty_on_hand' => 0]);
        $milk = Material::create(['reference' => 'RM-9', 'name' => 'Susu', 'qty_on_hand' => 5]);
        $bom = Bom::create(['reference' => 'BOM/T2', 'product_id' => $product->id, 'quantity' => 1]);
        $bom->lines()->create(['material_id' => $milk->id, 'quantity' => 1]);
        $bom->lines()->create(['material_id' => $milk->id, 'quantity' => 1]); // baris ganda (lewat model)

        $id = $this->postJson('/api/manufacturing-orders', [
            'product_id' => $product->id, 'bom_id' => $bom->id, 'quantity_to_produce' => 2,
        ])->json('id');
        $this->advance($id, 'Confirmed');
        $this->advance($id, 'In Progress');
        $this->advance($id, 'Done')->assertOk();

        $this->assertEquals(1, (float) $milk->fresh()->qty_on_hand); // 5 - (1+1) x 2
        $this->assertEquals(2, (float) $product->fresh()->qty_on_hand);
    }

    public function test_non_tracked_material_is_not_consumed(): void
    {
        [$id, , , $egg] = $this->setupMo();
        $egg->update(['track_inventory' => false]);
        $this->advance($id, 'Confirmed');
        $this->advance($id, 'In Progress');
        $this->advance($id, 'Done')->assertOk();

        $this->assertEquals(50, (float) $egg->fresh()->qty_on_hand);
    }

    public function test_bom_must_belong_to_product_and_done_mo_is_locked(): void
    {
        [$id, $product] = $this->setupMo();
        $other = Product::create(['reference' => 'FG-X', 'name' => 'Lain']);
        $this->postJson('/api/manufacturing-orders', [
            'product_id' => $other->id, 'bom_id' => Bom::first()->id, 'quantity_to_produce' => 1,
        ])->assertStatus(422)->assertJsonValidationErrors('bom_id');

        $this->advance($id, 'Confirmed');
        $this->advance($id, 'In Progress');
        $this->advance($id, 'Done')->assertOk();
        $this->putJson("/api/manufacturing-orders/{$id}", ['quantity_to_produce' => 1])->assertStatus(422);
        $this->deleteJson("/api/manufacturing-orders/{$id}")->assertStatus(422);
    }
}
