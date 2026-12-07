<?php

namespace Database\Seeders;

use App\Models\Bom;
use App\Models\Material;
use App\Models\Product;
use App\Models\Vendor;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /**
     * Data awal Lucky Cake House. Aman dijalankan berulang (pakai updateOrCreate).
     */
    public function run(): void
    {
        $this->seedVendors();
        $this->seedProducts();
        $this->seedMaterials();
        $this->seedBoms();
    }

    private function seedVendors(): void
    {
        // [nama, tipe, alamat, kota, telepon, email]
        $vendors = [
            ['PT Sumber Bahan Bakery', 'Company', 'Jl. Raya Sawojajar No. 12', 'Malang', '(0341) 555-0101', 'sumberbahan@example.com'],
            ['PT Manis Gula Indah', 'Company', 'Jl. Brawijaya No. 45', 'Kediri', '(0354) 555-0102', 'manisgula@example.com'],
            ['CV Ternak Sejahtera', 'Company', 'Jl. Anggrek No. 8', 'Blitar', '(0342) 555-0103', 'ternaksejahtera@example.com'],
            ['CV Mitra Dairy & Ingredients', 'Company', 'Jl. Soekarno Hatta No. 21', 'Malang', '(0341) 555-0104', 'mitradairy@example.com'],
            ['CV Kakao Nusantara', 'Company', 'Jl. Rungkut Industri No. 3', 'Surabaya', '(031) 555-0105', 'kakaonusantara@example.com'],
            ['Toko Sinar Bahan Kue', 'Company', 'Jl. Kawi No. 17', 'Malang', '(0341) 555-0106', 'sinarbahankue@example.com'],
            ['CV Aroma Vanila', 'Company', 'Jl. Kenjeran No. 56', 'Surabaya', '(031) 555-0107', 'aromavanila@example.com'],
            ['PT Ragi Mekar', 'Company', 'Jl. Raya Waru No. 9', 'Sidoarjo', '(031) 555-0108', 'ragimekar@example.com'],
            ['Anthony Morgan', 'Individual', 'Jl. Gajayana No. 30', 'Malang', '(0341) 555-0109', 'morgananthony@example.com'],
            ['Brechmans Jaya', 'Individual', 'Jl. Bunga Merak No. 5', 'Malang', '(0341) 555-0110', 'brechmansjaya@example.com'],
        ];

        foreach ($vendors as [$name, $type, $street, $city, $phone, $email]) {
            Vendor::updateOrCreate(['name' => $name], [
                'vendor_type' => $type,
                'street' => $street,
                'city' => $city,
                'state' => 'Jawa Timur',
                'country' => 'Indonesia',
                'phone' => $phone,
                'email' => $email,
                'status' => 'Active',
            ]);
        }

        // Kontak orang dari PT Sumber Bahan Bakery
        $parent = Vendor::where('name', 'PT Sumber Bahan Bakery')->firstOrFail();

        Vendor::updateOrCreate(['name' => 'Anna Lee'], [
            'vendor_type' => 'Individual',
            'parent_id' => $parent->id,
            'street' => 'Jl. Raya Sawojajar No. 12',
            'city' => 'Malang',
            'state' => 'Jawa Timur',
            'country' => 'Indonesia',
            'phone' => '(0341) 555-0111',
            'email' => 'anna.lee@example.com',
            'status' => 'Active',
        ]);
    }

    private function seedProducts(): void
    {
        // [kode, nama, kategori, harga jual, stok]
        $products = [
            ['FG-001', 'Chocolate Cake', 'Cake', 45000, 100],
            ['FG-002', 'Butter Croissant', 'Pastry', 25000, 100],
            ['FG-003', 'Milk Bread', 'Bread', 15000, 100],
        ];

        foreach ($products as [$ref, $name, $category, $price, $stock]) {
            Product::updateOrCreate(['reference' => $ref], [
                'name' => $name,
                'product_type' => 'Goods',
                'track_inventory' => true,
                'category' => $category,
                'unit' => 'pcs',
                'qty_on_hand' => $stock,
                'sales_price' => $price,
                'status' => 'Active',
            ]);
        }
    }

    private function seedMaterials(): void
    {
        // [kode, nama, satuan, harga, stok, vendor (null = internal)]
        $materials = [
            ['RM-001', 'Tepung Terigu', 'kg', 14000, 8, 'PT Sumber Bahan Bakery'],
            ['RM-002', 'Gula Pasir', 'kg', 17500, 9, 'PT Manis Gula Indah'],
            ['RM-003', 'Telur', 'pcs', 2500, 50, 'CV Ternak Sejahtera'],
            ['RM-004', 'Butter', 'kg', 180000, 6.5, 'CV Mitra Dairy & Ingredients'],
            ['RM-005', 'Cocoa Powder', 'kg', 100000, 6.5, 'CV Kakao Nusantara'],
            ['RM-006', 'Susu', 'L', 25000, 9, 'CV Mitra Dairy & Ingredients'],
            ['RM-007', 'Baking Powder', 'kg', 80000, 1.2, 'Toko Sinar Bahan Kue'],
            ['RM-008', 'Baking Soda', 'kg', 60000, 0.6, 'Toko Sinar Bahan Kue'],
            ['RM-009', 'Vanilla Extract', 'L', 300000, 1.6, 'CV Aroma Vanila'],
            ['RM-010', 'Whipping Cream', 'L', 75000, 11, 'CV Mitra Dairy & Ingredients'],
            ['RM-011', 'Ragi', 'kg', 70000, 2.5, 'PT Ragi Mekar'],
            ['RM-012', 'Garam', 'kg', 12000, 4.65, 'Anthony Morgan'],
            ['RM-013', 'Air', 'L', 5000, 493.5, null],
            ['RM-014', 'Milk Powder', 'kg', 90000, 4, 'Brechmans Jaya'],
            ['RM-015', 'Bread Improver', 'kg', 65000, 2.7, 'PT Ragi Mekar'],
        ];

        foreach ($materials as [$ref, $name, $unit, $cost, $stock, $vendorName]) {
            Material::updateOrCreate(['reference' => $ref], [
                'name' => $name,
                'product_type' => 'Goods',
                'track_inventory' => true,
                'unit' => $unit,
                'qty_on_hand' => $stock,
                'cost' => $cost,
                'vendor_id' => $vendorName ? Vendor::where('name', $vendorName)->value('id') : null,
                'status' => 'Active',
            ]);
        }
    }

    private function seedBoms(): void
    {
        // Bahan untuk 1 produk: kode bahan => jumlah
        $boms = [
            'BOM/00001' => ['FG-001', [ // Chocolate Cake
                'RM-001' => 0.3, 'RM-002' => 0.15, 'RM-003' => 1, 'RM-004' => 0.04, 'RM-006' => 0.1,
                'RM-005' => 0.025, 'RM-007' => 0.008, 'RM-008' => 0.004, 'RM-009' => 0.004, 'RM-010' => 0.02,
            ]],
            'BOM/00002' => ['FG-002', [ // Butter Croissant
                'RM-001' => 0.12, 'RM-002' => 0.015, 'RM-003' => 0.5, 'RM-004' => 0.05, 'RM-006' => 0.04,
                'RM-011' => 0.003, 'RM-012' => 0.002, 'RM-013' => 0.03, 'RM-014' => 0.005, 'RM-015' => 0.002,
            ]],
            'BOM/00003' => ['FG-003', [ // Milk Bread
                'RM-001' => 0.1, 'RM-002' => 0.015, 'RM-003' => 0.5, 'RM-004' => 0.015, 'RM-006' => 0.04,
                'RM-011' => 0.002, 'RM-012' => 0.0015, 'RM-013' => 0.025, 'RM-014' => 0.005, 'RM-015' => 0.001,
            ]],
        ];

        foreach ($boms as $reference => [$productRef, $lines]) {
            $bom = Bom::updateOrCreate(['reference' => $reference], [
                'product_id' => Product::where('reference', $productRef)->value('id'),
                'quantity' => 1,
                'bom_type' => 'Manufacture',
            ]);

            $bom->lines()->delete();

            foreach ($lines as $materialRef => $quantity) {
                $bom->lines()->create([
                    'material_id' => Material::where('reference', $materialRef)->value('id'),
                    'quantity' => $quantity,
                ]);
            }
        }
    }
}
