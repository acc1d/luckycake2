# Lucky Cake House — Backend ERP

Backend API (Laravel + MySQL) untuk ERP Lucky Cake House: Vendor, Bahan Baku, Produk, BoM, Manufacturing Order (MO), RFQ / Purchase Order, dan Vendor Bills.
Frontend (React) mengambil data dari API ini. **Nama field di JSON = nama kolom di tabel.**

## Cara menjalankan

Butuh PHP 8.3+, Composer, dan MySQL.

```bash
git clone <url-repo-ini>
cd lucky-cake-house-erp

composer install
cp .env.example .env          # Windows PowerShell: copy .env.example .env
php artisan key:generate
```

Buat database kosong bernama `lucky_cake_house` di MySQL, lalu cek `DB_USERNAME` / `DB_PASSWORD` di `.env`. Setelah itu:

```bash
php artisan migrate --seed    # buat tabel + isi data awal
php artisan storage:link      # supaya gambar upload bisa dibuka lewat URL
php artisan serve             # API jalan di http://localhost:8000/api
```

`--seed` aman dijalankan berulang (data awal di-update, tidak dobel).

## Endpoint

Semua pakai `apiResource` (GET list, POST, GET detail, PUT/PATCH, DELETE), response berupa JSON biasa tanpa pembungkus `data`.
Kolom angka (qty, harga) dikirim sebagai string desimal, mis. `"0.0015"`, supaya presisinya terjaga.

| Endpoint | Keterangan |
| --- | --- |
| `/api/products` | Produk. Filter: `?search=`, `?status=` |
| `/api/materials` | Bahan baku. `vendor_id` boleh kosong (mis. Air) |
| `/api/vendors` | Vendor. Filter: `?search=`, `?vendor_type=Company`. `parent_id` untuk kontak orang dari perusahaan |
| `/api/boms` | Resep. Disimpan sekalian dengan `lines` |
| `/api/manufacturing-orders` | MO. Filter: `?state=Draft` |
| `/api/purchase-orders` | RFQ/PO. Disimpan sekalian dengan `lines`. Filter: `?state=RFQ`, `?billing_status=Waiting Bills` |
| `/api/purchase-orders/{id}/receive` | `POST` tanpa body. Barang diterima: `qty_on_hand` bahan bertambah sesuai quantity baris PO, `receipt_status` = `Fully Received`, `receipt_date` = hari ini, `billing_status` = `Waiting Bills`. Ditolak (422) jika state bukan `Purchase Order` atau sudah `Fully Received`. |
| `/api/bills` | Vendor Bills. Create/Save Draft, edit/hapus Draft, list dan detail. |
| `/api/bills/{id}/post` | Post Bill dan menghasilkan nomor `BILL/YYYY/MM/0001`. |
| `/api/bills/{id}/payments` | Register Payment + Validate (pelunasan penuh). |

### BoM — `POST /api/boms`

```json
{
  "product_id": 1,
  "quantity": 1,
  "lines": [
    { "material_id": 1, "quantity": 0.3 },
    { "material_id": 2, "quantity": 0.15 }
  ]
}
```

`reference` boleh dikosongkan, otomatis jadi `BOM/00001`, dst. Kalau `lines` dikirim saat `PUT`, seluruh isi resep diganti.

### Manufacturing Order — `POST /api/manufacturing-orders`

```json
{ "product_id": 1, "bom_id": 1, "quantity_to_produce": 10, "planned_date": "2026-11-10", "responsible": "Acid" }
```

- Nomor otomatis `MO/00001`, `MO/00002`, dst. Status awal `Draft`.
- Ganti status lewat `PUT` dengan `{ "state": "Confirmed" }`. Urutan: Draft → Confirmed → In Progress → Done (maju satu langkah, tidak boleh mundur/loncat).
- Saat jadi **Done**: stok bahan berkurang (jumlah di BoM × jumlah produksi), stok produk bertambah. Kalau stok bahan kurang, status ditolak (422) dan pesannya menyebut bahan apa yang kurang. MO yang sudah Done tidak bisa diubah/dihapus.
- BoM yang dipilih harus milik produk yang dipilih.

### RFQ — `POST /api/purchase-orders`

```json
{
  "vendor_id": 1,
  "vendor_reference": "SO-123",
  "order_date": "2026-11-02",
  "lines": [
    { "material_id": 1, "quantity": 20, "unit_price": 14000 }
  ]
}
```

- Nomor otomatis `P00001`, `P00002`, dst. Status awal `RFQ`.
- Status: RFQ → RFQ Sent → Purchase Order (harus maju satu tahap; mengirim state yang sama tidak masalah). Saat menjadi **Purchase Order**, `billing_status` menjadi `Nothing to Bill`, `receipt_status` menjadi `Not Received`, dan `confirmation_date` diisi otomatis. PO tidak bisa diedit atau dihapus lagi.
- Dihitung di backend (nilai `untaxed_amount`, `tax_amount`, `total_amount` dari frontend diabaikan):
  - `subtotal` = qty × harga
  - pajak 12% (Non-Luxury Good) = subtotal × 11/12 × 12%
  - total = semua subtotal + pajak
- `unit_price` kosong → pakai `cost` bahan. Field `tax` tidak dikirim → kena pajak default (`Non-Luxury Good 12%`); kirim `"tax": null` untuk baris tanpa pajak.
- Kalau `lines` dikirim saat `PUT`, seluruh baris diganti dan total dihitung ulang.

### Vendor Bill — `POST /api/bills`

```json
{
  "purchase_order_id": 1,
  "bill_reference": "INV-VENDOR-001",
  "bill_date": "2026-11-07",
  "accounting_date": "2026-11-07",
  "payment_terms": "Immediate"
}
```

- Bill hanya bisa dibuat dari PO berstatus `Purchase Order` dengan `billing_status` `Waiting Bills`.
- Saat Bill dibuat, vendor dan nilai untaxed/tax/total disalin dari PO; status PO menjadi `Fully Billed`. Satu PO hanya memiliki satu Bill sesuai alur tugas.
- Bill baru berstatus `Draft`; hanya Draft yang bisa diedit/dihapus. Menghapus Draft mengembalikan PO ke `Waiting Bills`.
- `POST /api/bills/{id}/post` mengubah status menjadi `Posted` dan membuat nomor `BILL/YYYY/MM/0001` berdasarkan bulan tanggal Bill.
- `POST /api/bills/{id}/payments` menerima `payment_journal`, `payment_date`, dan `payment_memo`. Sesuai skema Notion yang tidak menyediakan kolom nominal pembayaran, endpoint ini mencatat pelunasan penuh: `amount_due = 0` dan `payment_state = Paid`. Bill harus sudah Posted.

### Upload gambar (produk, bahan baku, vendor)

Kirim sebagai `multipart/form-data` dengan field `image` (PNG/JPG/WEBP, maks 2 MB). Response berisi `image_path` dan `image_url`.
Untuk update lewat form-data, pakai `POST` dengan field tambahan `_method=PUT` (PHP tidak membaca file dari request PUT). Hapus gambar: kirim `remove_image=1`.
Boolean di form-data kirim sebagai `1` / `0`.

### Error

Validasi gagal → `422` dengan pesan per field. Menghapus data yang masih dipakai data lain → `409`.

## Data awal (seeder)

3 produk (FG-001..003), 15 bahan baku (RM-001..015), 11 vendor (termasuk kontak Anna Lee dari PT Sumber Bahan Bakery), dan 3 BoM (`BOM/00001..3`). Stok awal produk dan material mengikuti angka Notion.

## Struktur kode

- `database/migrations` — tabel inti, termasuk Purchase Order billing fields dan Bills
- `app/Models` — model + relasi
- `app/Http/Controllers` — `CrudController` (dasar untuk Product/Material/Vendor), `BomController`, `ManufacturingOrderController`, `PurchaseOrderController`, `BillController`
- `app/Support/ReferenceGenerator.php` — penomoran otomatis
- `database/seeders/DatabaseSeeder.php` — data awal
- `routes/api.php` — rute API
