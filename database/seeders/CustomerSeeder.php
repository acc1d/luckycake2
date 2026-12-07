<?php

namespace Database\Seeders;

use App\Models\Customer;
use Illuminate\Database\Seeder;

/**
 * Data awal 5 customer modul Sales (data dari patch fitur Customer).
 *
 * Bisa dijalankan sendiri tanpa menyentuh Products/Materials/BoM:
 *   php artisan db:seed --class=CustomerSeeder
 *
 * Aman dijalankan berulang: customer dicari berdasarkan nama dan HANYA dibuat kalau belum ada
 * (firstOrCreate), jadi tidak dobel dan tidak menimpa perubahan yang sudah dilakukan lewat API.
 */
class CustomerSeeder extends Seeder
{
    public function run(): void
    {
        // [nama, tipe, jalan, ZIP, telepon, email, tags, payment terms]
        $customers = [
            ['Toko Roti Bahagia', 'Company', 'Jl. Ijen No. 25', '65119', '(0341) 555-0201 / 0812-3456-0201', 'tokorotibahagia@example.com', 'Toko Roti', 'Immediate Payment'],
            ['Kafe Kopi Senja', 'Company', 'Jl. Soekarno Hatta No. 8', '65141', '(0341) 555-0202 / 0812-3456-0202', 'kafekopisenja@example.com', 'Kafe', 'Immediate Payment'],
            ['CV Catering Berkah Rasa', 'Company', 'Jl. Sulfat No. 14', '65123', '(0341) 555-0203 / 0812-3456-0203', 'berkahrasa@example.com', 'Catering', '15 Days'],
            ['Bayu bin Jaya', 'Individual', 'Jl. Bunga Kumis Kucing No. 7', '65142', '+62 812-3456-0204', 'bayu.binjaya@example.com', 'Pelanggan Perorangan', 'Immediate Payment'],
            ['Samuel Ace', 'Individual', 'Jl. Kawi Atas No. 3', '65116', '+62 813-4567-0205', 'samuel.ace@example.com', 'Reseller', 'Immediate Payment'],
        ];

        foreach ($customers as [$name, $type, $street, $zip, $phone, $email, $tags, $terms]) {
            Customer::firstOrCreate(['name' => $name], [
                'customer_type' => $type,
                'street' => $street,
                'city' => 'Malang',
                'state' => 'Jawa Timur',
                'zip' => $zip,
                'country' => 'Indonesia',
                'phone' => $phone,
                'email' => $email,
                'tags' => $tags,
                'payment_terms' => $terms,
                'status' => 'Active',
            ]);
        }
    }
}
