<?php

namespace Tests\Feature;

use App\Models\Bom;
use App\Models\Material;
use App\Models\Product;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ReferenceGeneratorTest extends TestCase
{
    use RefreshDatabase;

    public function test_next_bom_reference_uses_highest_number_not_latest_record_id(): void
    {
        $product = Product::create(['reference' => 'FG-REF', 'name' => 'Produk Uji']);
        $material = Material::create(['reference' => 'RM-REF', 'name' => 'Bahan Uji']);

        Bom::create([
            'reference' => 'BOM/00010',
            'product_id' => $product->id,
            'quantity' => 1,
        ]);
        Bom::create([
            'reference' => 'BOM/00002',
            'product_id' => $product->id,
            'quantity' => 1,
        ]);

        $response = $this->postJson('/api/boms', [
            'product_id' => $product->id,
            'quantity' => 1,
            'lines' => [['material_id' => $material->id, 'quantity' => 1]],
        ])->assertCreated();

        $this->assertSame('BOM/00011', $response->json('reference'));
    }
}
