<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\Material;
use App\Models\Product;
use App\Models\Vendor;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Regresi bug "sometimes|required" di dalam array rule (fix_validasi_update_acid.diff)
 * + CRUD dasar Product / Material / Vendor / Customer.
 */
class CrudValidationTest extends TestCase
{
    use RefreshDatabase;

    public function test_product_partial_update_does_not_crash_and_keeps_other_fields(): void
    {
        $p = Product::create(['reference' => 'FG-9', 'name' => 'Roti', 'category' => 'Bread', 'sales_price' => 1000, 'qty_on_hand' => 7]);

        $this->putJson("/api/products/{$p->id}", ['name' => 'Roti Baru'])
            ->assertOk()
            ->assertJsonPath('name', 'Roti Baru')
            ->assertJsonPath('reference', 'FG-9')
            ->assertJsonPath('category', 'Bread');

        $this->assertEquals(7, (float) $p->fresh()->qty_on_hand);
        $this->assertSame(1, Product::count());
    }

    public function test_product_update_with_same_reference_is_allowed_but_duplicate_of_other_is_rejected(): void
    {
        $a = Product::create(['reference' => 'A', 'name' => 'A']);
        Product::create(['reference' => 'B', 'name' => 'B']);

        $this->putJson("/api/products/{$a->id}", ['reference' => 'A', 'name' => 'A2'])->assertOk();
        $this->putJson("/api/products/{$a->id}", ['reference' => 'B'])->assertStatus(422)->assertJsonValidationErrors('reference');
    }

    public function test_required_fields_stay_required_on_create_and_on_update(): void
    {
        $this->postJson('/api/products', ['name' => 'tanpa referensi'])->assertStatus(422)->assertJsonValidationErrors('reference');
        $this->postJson('/api/materials', ['reference' => 'M'])->assertStatus(422)->assertJsonValidationErrors('name');
        $this->postJson('/api/vendors', [])->assertStatus(422)->assertJsonValidationErrors('name');

        $p = Product::create(['reference' => 'P', 'name' => 'P']);
        $this->putJson("/api/products/{$p->id}", ['name' => ''])->assertStatus(422)->assertJsonValidationErrors('name');
        $this->putJson("/api/products/{$p->id}", ['name' => null])->assertStatus(422);
    }

    public function test_material_and_vendor_partial_update_work(): void
    {
        $m = Material::create(['reference' => 'RM-X', 'name' => 'Tepung', 'qty_on_hand' => 3]);
        $this->putJson("/api/materials/{$m->id}", ['name' => 'Tepung Premium'])->assertOk()->assertJsonPath('name', 'Tepung Premium');
        $this->assertEquals(3, (float) $m->fresh()->qty_on_hand);

        $v = Vendor::create(['name' => 'PT A', 'city' => 'Malang']);
        $this->putJson("/api/vendors/{$v->id}", ['name' => 'PT A Baru'])->assertOk()->assertJsonPath('city', 'Malang');
        $this->putJson("/api/vendors/{$v->id}", ['parent_id' => $v->id])->assertStatus(422)->assertJsonValidationErrors('parent_id');
    }

    public function test_null_for_defaulted_column_keeps_database_default(): void
    {
        $response = $this->postJson('/api/products', ['reference' => 'D', 'name' => 'D', 'unit' => null, 'status' => null])->assertCreated();

        $this->assertSame('pcs', $response->json('unit'));
        $this->assertSame('Active', $response->json('status'));
    }

    public function test_delete_returns_204_and_404_afterwards(): void
    {
        $p = Product::create(['reference' => 'Z', 'name' => 'Z']);
        $this->deleteJson("/api/products/{$p->id}")->assertNoContent();
        $this->getJson("/api/products/{$p->id}")->assertNotFound();
    }

    public function test_vendor_used_by_purchase_order_cannot_be_deleted_returns_409(): void
    {
        $vendor = Vendor::create(['name' => 'PT Dipakai']);
        $material = Material::create(['reference' => 'MM', 'name' => 'MM']);
        $this->postJson('/api/purchase-orders', [
            'vendor_id' => $vendor->id,
            'lines' => [['material_id' => $material->id, 'quantity' => 1, 'unit_price' => 100]],
        ])->assertCreated();

        $this->deleteJson("/api/vendors/{$vendor->id}")->assertStatus(409);
    }

    // ---------- Customer ----------

    private function customerPayload(array $override = []): array
    {
        return array_merge([
            'name' => 'Toko Uji',
            'street' => 'Jl. Uji No. 1',
            'email' => 'uji@example.com',
        ], $override);
    }

    public function test_customer_crud(): void
    {
        $created = $this->postJson('/api/customers', $this->customerPayload())
            ->assertCreated()
            ->assertJsonPath('customer_type', 'Company')
            ->assertJsonPath('country', 'Indonesia')
            ->assertJsonPath('payment_terms', 'Immediate Payment')
            ->assertJsonPath('status', 'Active');
        $id = $created->json('id');

        $this->getJson('/api/customers')->assertOk()->assertJsonCount(1);
        $this->getJson("/api/customers/{$id}")->assertOk()->assertJsonPath('name', 'Toko Uji');
        $this->getJson('/api/customers?search=Uji')->assertOk()->assertJsonCount(1);
        $this->getJson('/api/customers?search=tidak-ada')->assertOk()->assertJsonCount(0);

        $this->putJson("/api/customers/{$id}", ['city' => 'Malang'])
            ->assertOk()
            ->assertJsonPath('city', 'Malang')
            ->assertJsonPath('email', 'uji@example.com');

        $this->deleteJson("/api/customers/{$id}")->assertNoContent();
        $this->assertSame(0, Customer::count());
    }

    public function test_customer_validation(): void
    {
        $this->postJson('/api/customers', [])->assertStatus(422)->assertJsonValidationErrors(['name', 'street', 'email']);
        $this->postJson('/api/customers', $this->customerPayload(['customer_type' => 'Foo']))->assertStatus(422)->assertJsonValidationErrors('customer_type');
        $this->postJson('/api/customers', $this->customerPayload(['payment_terms' => '99 Days']))->assertStatus(422)->assertJsonValidationErrors('payment_terms');
        $this->postJson('/api/customers', $this->customerPayload(['email' => 'bukan-email']))->assertStatus(422)->assertJsonValidationErrors('email');

        $id = $this->postJson('/api/customers', $this->customerPayload())->json('id');
        $this->putJson("/api/customers/{$id}", ['email' => null])->assertStatus(422)->assertJsonValidationErrors('email');
        $this->putJson("/api/customers/{$id}", ['status' => 'Archived'])->assertStatus(422)->assertJsonValidationErrors('status');
    }
}
