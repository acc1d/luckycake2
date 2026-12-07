# Menguji API dengan Postman

1. Jalankan server: `php artisan serve` (API di `http://localhost:8000/api`). Pastikan sudah `php artisan migrate --seed` (database baru) dan `php artisan storage:link`.
2. Postman → **Import** → pilih `docs/LuckyCakeHouseERP.postman_collection.json`. Variabel koleksi `base_url` sudah diisi `http://localhost:8000/api`.
3. Setiap request sudah membawa header `Accept: application/json` (wajib agar error muncul sebagai JSON, bukan halaman HTML).
4. ID pada URL contoh (`/1`) perlu disesuaikan dengan ID di database Anda (lihat hasil request List).

## Urutan alur yang disarankan
1. **Manufacturing Order:** Create MO → `-> Confirmed` → `-> In Progress` → `-> Done`. Cek stok lewat List Products / Materials (berubah hanya saat Done). Mengirim Done lagi harus 422.
2. **Pembelian:** Create RFQ → `RFQ Sent` → `Purchase Order` → **Receive** (stok material bertambah) → **Create Bill** → **Post Bill** (nomor `BILL/YYYY/MM/0001`) → **Register Payment**.
3. **Customer:** Create / List / Update / Delete. Tambah data awal Customer saja: `php artisan db:seed --class=CustomerSeeder`.

## Upload gambar
Pakai request bertipe **form-data**: field `image` bertipe *File* (PNG/JPG/WEBP, maks 2 MB). Untuk mengubah gambar via form-data gunakan `POST` + field `_method=PUT` (sudah disiapkan di koleksi). Hapus gambar: `remove_image=1`.

## Hasil yang diharapkan
Validasi gagal → 422 `{"message","errors":{...}}`; ID tidak ada → 404; data masih dipakai → 409. Detail per endpoint: `docs/API.md`.
