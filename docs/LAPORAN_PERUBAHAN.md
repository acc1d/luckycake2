# Laporan Perubahan & Pengujian

## Status pengujian (jujur)
Catatan awal dari pemeriksaan ZIP sebelumnya: environment saat itu belum memiliki PHP/Composer. Pada pass targeted berikutnya PHP 8.4 tersedia sehingga syntax check dapat dijalankan ulang. Composer dan folder `vendor/` tetap tidak tersedia, sehingga PHPUnit, migration, seeder, dan route check belum dapat dijalankan. Jalankan `composer install` lalu `php artisan test` di mesin Anda sebelum dipakai.

| Pengujian | Status | Keterangan |
|---|---|---|
| PHP Syntax | PASS (targeted pass) | `php -l` dijalankan pada seluruh 68 file PHP; tidak ada syntax error. |
| Route Check | NOT TESTED | Dibaca manual: tidak ada route duplikat; `customers` ditambahkan. `php artisan route:list` belum dijalankan. |
| Migration | NOT TESTED | Migration customers dari patch dibaca manual; tidak ada migration baru yang saya tambahkan. |
| Seeder | NOT TESTED | Test ditulis (`CustomerSeederTest`), belum dijalankan. |
| Customer CRUD | NOT TESTED | Test ditulis (`CrudValidationTest`). |
| Product / Material / Vendor CRUD | NOT TESTED | Test ditulis (`CrudValidationTest`). |
| Manufacturing Order | NOT TESTED | Test ditulis (`ManufacturingOrderTest`). |
| Purchase Order | NOT TESTED | Test ditulis (`PurchaseOrderTaxAndReceiveEdgeTest`). |
| Receive | NOT TESTED | Test lama dan baru ada, belum dijalankan. |
| Bill | NOT TESTED | Test ditulis (`BillPaymentTest`). |
| Payment | NOT TESTED | Test ditulis (`BillPaymentTest`). |
| Image Upload | NOT TESTED | Test ditulis (`ImageUploadTest`), butuh ekstensi GD (dan dukungan WEBP di GD). |

## File
**Ditambahkan:** `app/Http/Controllers/CustomerController.php`, `app/Models/Customer.php`, `database/migrations/2026_11_13_000001_create_customers_table.php` (ketiganya dari patch Customer, tanpa perubahan isi), `database/seeders/CustomerSeeder.php`, `docs/API.md`, `docs/LAPORAN_PERUBAHAN.md`, dan lima file test di `tests/Feature/`.
**Dimodifikasi:** `routes/api.php` (customers), `CrudController`, `ProductController`, `MaterialController`, `VendorController` (patch validasi), `DatabaseSeeder` (memanggil `CustomerSeeder`, peringatan ditambahkan), `ManufacturingOrderController`, `PurchaseOrderController`, `BillController`, `README.md`.
**Dihapus:** tidak ada.

## Patch
- **Customer:** terapkan bersih (`git apply --check` lolos). Satu perbedaan dari patch: data customer dipindah dari `DatabaseSeeder::seedCustomers()` ke `CustomerSeeder`, dengan `firstOrCreate` (bukan `updateOrCreate`) agar tidak menimpa data yang sudah diedit. Isi 5 customer tetap sama.
- **Validasi edit:** sumber bug ada di `CrudController::required()` yang mengembalikan string `'sometimes|required'`; saat dimasukkan sebagai satu elemen array rule, Laravel tidak memecahnya di tanda `|`, sehingga rule tidak dikenali. Patch mengubahnya menjadi array dan di-spread di Product, Material, dan Vendor. Saya memeriksa semua pemakai `required()`: tidak ada yang tertinggal. `CustomerController` memakai array sendiri sehingga aman.

## Temuan dan perbaikan
| # | Temuan | Tindakan |
|---|---|---|
| 1 | `DatabaseSeeder` memakai `updateOrCreate` dan mereset `qty_on_hand` serta menulis ulang BoM; README sebelumnya menyebutnya "aman diulang". | Customer dipisah ke `CustomerSeeder`; peringatan di seeder dan README. |
| 2 | Nomor Bill: nomor berikutnya diambil dari Bill ber-id terbesar. Bill A, B, C dibuat lalu di-Post urutan C, A, B menghasilkan nomor kembar (error unique 500). | Ambil nomor terbesar yang terpakai di periode itu; ulang maks. 3 kali jika bentrok unique pada request bersamaan. |
| 3 | MO Done: jika material yang sama ada di dua baris BoM, stok dikurangi dari salinan terpisah sehingga pengurangan pertama tertimpa. API BoM menolak baris kembar, tetapi database tidak. | Kebutuhan dijumlahkan per material. |
| 4 | Pajak dihitung dengan float; kasus setengah sen (1,50 × 11% = 0,165) bisa dibulatkan ke bawah. | Dihitung dalam sen integer, setengah dibulatkan ke atas. Rumus tidak berubah (11/12 × 12% = 11%). |
| 5 | Receive menambah stok material walau `track_inventory = false`, sedangkan MO mengabaikan material seperti itu. | **Perubahan perilaku bisnis, lihat di bawah.** |

**Keputusan track_inventory pada Receive.** Sebelumnya stok bertambah untuk semua material. Saya ubah agar hanya material `track_inventory = true` yang bertambah, selaras dengan MO (stok material tak terlacak tidak pernah berkurang di MO, jadi akan naik terus tanpa batas). Seluruh material seed bernilai `true`, jadi data awal tidak terpengaruh. Untuk mengembalikan perilaku lama, hapus blok `if (! $material->track_inventory) { continue; }` di `PurchaseOrderController::receive()`.

## Diperiksa dan tidak ditemukan bug (hanya dibaca, belum dijalankan)
- Urutan `fill()` / state di `ManufacturingOrderController::update`: `state` dikeluarkan dari `$data` sebelum `fill()`, jadi perbandingan state lama vs baru benar. Done terkirim dua kali ditolak 422 (tidak memproses ulang). Stok kurang → rollback, tidak ada stok negatif.
- Receive: lock baris PO + transaksi, tolak non-PO dan Fully Received, status terupdate.
- Create Bill: harus `Waiting Bills` (artinya sudah diterima), unique `purchase_order_id` di DB, hapus Draft mengembalikan `Waiting Bills`.
- Image upload: PNG/JPG/WEBP, maks 2048 KB, file lama dihapus saat ganti/hapus gambar/hapus data.

## Belum diperbaiki / risiko yang tersisa
- Semua test belum dijalankan (lihat atas).
- `lockForUpdate` diabaikan di SQLite, jadi test tidak membuktikan keamanan request bersamaan; itu bergantung pada MySQL/InnoDB dan unique index.
- Penomoran Bill pada request bersamaan mengandalkan unique index + retry; belum diuji di MySQL.
- `tax` pada baris PO: string tidak kosong apa pun dianggap kena pajak 12%. Hanya ada satu jenis pajak di backend; jika frontend mengirim label seperti "No Tax" sebagai teks, akan tetap dipajaki. Perlu dicocokkan dengan frontend (kontrak yang terdokumentasi: `null` = tanpa pajak).
- Register Payment tidak punya field nominal (sesuai skema yang ada); validasi jumlah pembayaran tidak berlaku. Tidak saya tambahkan karena di luar spesifikasi.
- Update gambar lewat form-data harus `POST` + `_method=PUT` (batasan PHP, sudah ada di README).
- List endpoint tidak memakai pagination (perilaku asli).


---

## Perbaikan terarah tambahan (tanpa refactoring besar)

Struktur Laravel, route, nama tabel/kolom, bentuk respons JSON, dan alur bisnis dipertahankan. Perubahan dibatasi pada area berikut:

| Area | Perubahan | Dampak ke API |
|---|---|---|
| Upload gambar | File lama tidak dihapus sebelum update database berhasil. Jika insert/update gagal, upload baru dibersihkan dan file lama tetap dipertahankan. | Tidak mengubah kontrak upload atau respons JSON. |
| CRUD Product/Material/Vendor/Customer | Update dan delete mengunci baris database dalam transaksi. Ini mengurangi risiko update stok dari CRUD menimpa perubahan stok MO/Receive dan mengurangi race saat penghapusan. | Route dan field tetap sama. |
| BoM | Update dan delete mengunci baris BoM dalam transaksi. | Tidak mengubah format data. |
| Manufacturing Order | Pembuatan MO memeriksa kecocokan BoM di dalam transaksi; proses Done mengunci BoM; material dikunci berdasarkan urutan ID konsisten; delete memeriksa status dengan row lock. | State dan aturan bisnis tetap sama. |
| Purchase Order | Material pada Receive dikunci dengan urutan ID konsisten; delete dan pengecekan status dilakukan dalam transaksi dengan row lock. | Endpoint Receive dan respons tetap sama. |
| Bill | Update Draft menggunakan transaksi dan row lock agar tidak berlomba dengan Post/Payment. | Tidak mengubah kontrak Bill. |
| Nomor otomatis | ReferenceGenerator mencari suffix numerik terbesar, bukan mengandalkan ID record terakhir. | Format nomor tetap sama. |

### Test tambahan
- `ImageUploadTest::test_failed_database_update_keeps_old_image_and_cleans_new_upload`
- `ReferenceGeneratorTest::test_next_bom_reference_uses_highest_number_not_latest_record_id`

### Status verifikasi pass ini
- Integritas ZIP sumber: **PASS**.
- `php -l` untuk 68 file PHP: **PASS**.
- `php artisan test`: **BLOCKED**, karena `vendor/autoload.php` tidak ada (folder `vendor/` tidak disertakan) dan Composer tidak tersedia di environment pengerjaan.
- Migration, seeder, `route:list`, dan pengujian konkurensi MySQL: **belum dijalankan**.

### Batasan yang masih perlu diperhatikan
- `lockForUpdate` perlu diuji di MySQL/InnoDB; SQLite tidak memberikan perilaku lock yang sama.
- Generator nomor referensi mengambil nomor terbesar, tetapi request bersamaan pada tabel kosong tetap memerlukan pengujian konkurensi database nyata. Unique index tetap menjadi perlindungan terakhir.
- `tax` pada baris PO masih mengikuti kontrak sebelumnya: tidak dikirim = pajak default; null/kosong = tanpa pajak; string nonkosong = kena pajak. Frontend harus mengirim null untuk tanpa pajak.
- Payment masih pelunasan penuh karena skema tidak memiliki field nominal pembayaran.
- Seeder utama tetap dapat mengubah stok awal dan BoM. Jangan menjalankan `php artisan migrate --seed` pada database operasional yang sudah berisi data.

### File yang diubah pada pass targeted
- `app/Http/Controllers/Concerns/HandlesImages.php`
- `app/Http/Controllers/CrudController.php`
- `app/Http/Controllers/BomController.php`
- `app/Http/Controllers/ManufacturingOrderController.php`
- `app/Http/Controllers/PurchaseOrderController.php`
- `app/Http/Controllers/BillController.php`
- `app/Support/ReferenceGenerator.php`
- `tests/Feature/ImageUploadTest.php`
- `tests/Feature/ReferenceGeneratorTest.php`
- `docs/LAPORAN_PERUBAHAN.md`


### Pelengkap dokumentasi (pemeriksaan kelengkapan)
Ditambahkan `docs/POSTMAN.md` dan `docs/LuckyCakeHouseERP.postman_collection.json` (disusun dari `routes/api.php`; JSON divalidasi sintaksnya, koleksi belum dijalankan terhadap server). README menautkannya.
