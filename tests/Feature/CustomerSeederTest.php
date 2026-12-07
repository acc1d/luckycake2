<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\Material;
use App\Models\Product;
use Database\Seeders\CustomerSeeder;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CustomerSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_customer_seeder_alone_adds_five_customers_and_touches_nothing_else(): void
    {
        $product = Product::create(['reference' => 'FG-001', 'name' => 'Cake', 'qty_on_hand' => 42]);
        $material = Material::create(['reference' => 'RM-001', 'name' => 'Tepung', 'qty_on_hand' => 3]);

        $this->seed(CustomerSeeder::class);

        $this->assertSame(5, Customer::count());
        $this->assertEquals(42, (float) $product->fresh()->qty_on_hand);
        $this->assertEquals(3, (float) $material->fresh()->qty_on_hand);
        $this->assertSame(1, Product::count());
    }

    public function test_customer_seeder_is_idempotent_and_keeps_manual_edits(): void
    {
        $this->seed(CustomerSeeder::class);
        Customer::where('name', 'Samuel Ace')->update(['city' => 'Surabaya']);

        $this->seed(CustomerSeeder::class);

        $this->assertSame(5, Customer::count());
        $this->assertSame('Surabaya', Customer::where('name', 'Samuel Ace')->value('city'));
    }

    public function test_full_seeder_creates_expected_initial_data(): void
    {
        $this->seed(DatabaseSeeder::class);

        $this->assertSame(3, Product::count());
        $this->assertSame(15, Material::count());
        $this->assertSame(3, \App\Models\Bom::count());
        $this->assertSame(11, \App\Models\Vendor::count());
        $this->assertSame(5, Customer::count());

        $this->seed(DatabaseSeeder::class); // jalankan ulang di DB uji: tidak boleh dobel
        $this->assertSame(15, Material::count());
        $this->assertSame(5, Customer::count());
    }
}
