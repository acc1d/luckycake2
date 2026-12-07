# Dokumentasi API — Lucky Cake House ERP

Disusun dari source code final (routes/api.php dan controller). Base URL: `http://localhost:8000/api`.
Semua respons JSON tanpa pembungkus `data`. Nama field JSON = nama kolom tabel. Kolom desimal dikirim sebagai string (mis. `"0.0015"`, `"111000.00"`).
Kirim header `Accept: application/json`.

## Format error (seragam)

| Status | Kapan | Bentuk |
|---|---|---|
| 422 | Validasi / aturan bisnis ditolak | `{"message": "...", "errors": {"field": ["pesan"]}}` |
| 404 | ID tidak ditemukan | `{"message": "..."}` |
| 409 | Data tidak bisa dihapus karena dipakai data lain (Product/Material/Vendor/Customer/BoM) | `{"message": "..."}` |
| 422 | Hapus MO Done / PO yang sudah Purchase Order | `{"message": "..."}` |

## Rute

| Method | URL | Keterangan |
|---|---|---|
| GET/POST | `/products`, `/materials`, `/vendors`, `/customers` | list / buat |
| GET/PUT/PATCH/DELETE | `/products/{id}`, `/materials/{id}`, `/vendors/{id}`, `/customers/{id}` | detail / ubah / hapus |
| GET/POST | `/boms` ; GET/PUT/PATCH/DELETE `/boms/{id}` | resep + `lines` |
| GET/POST | `/manufacturing-orders` ; GET/PUT/PATCH/DELETE `/manufacturing-orders/{id}` | MO |
| GET/POST | `/purchase-orders` ; GET/PUT/PATCH/DELETE `/purchase-orders/{id}` | RFQ/PO + `lines` |
| POST | `/purchase-orders/{id}/receive` | terima barang (tanpa body) |
| GET/POST | `/bills` ; GET/PUT/PATCH/DELETE `/bills/{id}` | Vendor Bill |
| POST | `/bills/{id}/post` | Post Bill (tanpa body) |
| POST | `/bills/{id}/payments` | Register + Validate Payment |

Filter query: products `search,status`; materials `search,status`; vendors `search,status,vendor_type`; customers `search,status,customer_type`; boms `product_id`; manufacturing-orders `state`; purchase-orders `state,billing_status`; bills `state,payment_state`.
Semua list mengembalikan array biasa (tidak ada pagination).

## Products / Materials / Vendors / Customers

Update boleh parsial (`PUT`/`PATCH` hanya field yang diubah). Field wajib tetap wajib bila dikirim (tidak boleh kosong/null).
Kolom ber-default DB: kalau dikirim `null`, nilainya diabaikan (default dipertahankan).

| Resource | Wajib saat create | Catatan validasi |
|---|---|---|
| products | `reference` (unik, ≤50), `name` | `qty_on_hand` 0–99999999, `sales_price` ≥ 0 |
| materials | `reference` (unik), `name` | `vendor_id` boleh kosong, harus ada di vendors; `cost` ≥ 0 |
| vendors | `name` | `vendor_type` Company/Individual; `parent_id` ada di vendors dan ≠ dirinya; respons memuat `parent` dan `contacts` |
| customers | `name`, `street`, `email` | `customer_type` Company/Individual (default Company); `payment_terms` Immediate Payment / 15 Days / 30 Days; `status` Active/Inactive; `country` default Indonesia |

Contoh `POST /api/customers`
```json
{ "name": "Toko Roti Bahagia", "street": "Jl. Ijen No. 25", "email": "toko@example.com", "customer_type": "Company", "payment_terms": "15 Days" }
```
Respons `201`: seluruh kolom customers + `id`, `created_at`, `updated_at`, `image_url`.

### Upload gambar
`multipart/form-data`, field `image` (png/jpg/jpeg/webp, maks 2048 KB). Respons memuat `image_path` dan `image_url`.
Update dengan file: `POST /{resource}/{id}` + field `_method=PUT`. Hapus gambar: `remove_image=1`. Ganti/hapus gambar atau hapus data juga menghapus file lama di disk `public`. Jalankan `php artisan storage:link`.

## BoM
`POST /boms` `{ "product_id":1, "quantity":1, "lines":[{"material_id":1,"quantity":0.3}] }` — `reference` opsional (otomatis `BOM/00001`), `material_id` tidak boleh kembar dalam satu BoM. `PUT` dengan `lines` mengganti seluruh resep. Hapus BoM yang dipakai MO → 409.

## Manufacturing Order
`POST /manufacturing-orders` `{ "product_id":1, "bom_id":1, "quantity_to_produce":10, "planned_date":"2026-11-10", "responsible":"Acid" }` → 201, `state: "Draft"`, `reference: "MO/00001"`.
`PUT /manufacturing-orders/{id}` `{ "state": "Confirmed" }`. Urutan Draft → Confirmed → In Progress → Done, maju satu langkah.
Done: material (yang `track_inventory`) berkurang = qty BoM × (quantity_to_produce ÷ bom.quantity), dijumlahkan per material; stok Product (jika `track_inventory`) bertambah. Stok kurang → 422 pada `errors.state`, tidak ada perubahan. MO Done tidak bisa diubah/dihapus (422), jadi Done kedua kali tidak memproses ulang.

## Purchase Order
`POST /purchase-orders`
```json
{ "vendor_id":1, "vendor_reference":"SO-123", "order_date":"2026-11-02",
  "lines":[{"material_id":1,"quantity":20,"unit_price":14000}] }
```
- `tax` per baris: tidak dikirim → `Non-Luxury Good 12%`; `null`/kosong → tanpa pajak; string tidak kosong apa pun diperlakukan sebagai kena pajak 12%.
- subtotal = qty × harga; pajak = total subtotal kena pajak × 11/12 × 12%; total = untaxed + pajak. Nilai total dari klien diabaikan.
- Respons contoh: `"untaxed_amount":"280000.00","tax_amount":"30800.00","total_amount":"310800.00"`.
- `PUT {"state":"RFQ Sent"}` lalu `{"state":"Purchase Order"}` → `billing_status="Nothing to Bill"`, `receipt_status="Not Received"`, `confirmation_date`=hari ini. Setelah Purchase Order: edit dan hapus ditolak (422).

`POST /purchase-orders/{id}/receive` → 200 PO terbaru (dengan `lines.material`): `receipt_status="Fully Received"`, `receipt_date`=hari ini, `billing_status="Waiting Bills"`, stok material `track_inventory` bertambah per baris. 422 bila state bukan Purchase Order, sudah Fully Received, atau tanpa baris.

## Bill
`POST /bills` `{ "purchase_order_id":1, "bill_reference":"INV-1", "bill_date":"2026-11-07", "accounting_date":"2026-11-07", "payment_terms":"Immediate" }` → 201 `state:"Draft"`, `payment_state:"Not Paid"`, vendor dan total disalin dari PO, `amount_due`=total; PO menjadi `Fully Billed`. 422 bila PO belum Purchase Order / belum di-Receive / sudah ditagih (satu Bill per PO).
`PUT /bills/{id}` hanya Draft. `DELETE /bills/{id}` hanya Draft, PO kembali `Waiting Bills`.
`POST /bills/{id}/post` → `state:"Posted"`, `reference:"BILL/2026/11/0001"` (periode dari `bill_date`, urut per bulan). Post ulang → 422.
`POST /bills/{id}/payments` `{ "payment_journal":"Bank", "payment_date":"2026-11-10", "payment_memo":"Lunas" }` (journal dan date wajib) → `payment_state:"Paid"`, `amount_due:"0.00"`. Bill harus Posted; sudah Paid → 422. Tidak ada field nominal: pembayaran selalu pelunasan penuh (sesuai skema yang ada).
