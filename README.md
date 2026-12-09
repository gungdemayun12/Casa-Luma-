# Hadir

Sistem absensi karyawan berbasis Laravel 12, Inertia, React, dan TypeScript. Spesifikasi produk ada di [PRD](PRD-SISTEM-ABSENSI.md), backlog di [TASKS](TASKS-SISTEM-ABSENSI.md). MVP memakai satu perusahaan; bukan layanan SaaS multi-tenant.

## Menjalankan lokal

Prasyarat: PHP 8.3 dengan PDO SQLite/MySQL, GD, mbstring, OpenSSL, Composer, serta Node.js dan npm.

```sh
composer install
npm ci
```

Salin `.env.example` menjadi `.env`, lalu sesuaikan `APP_URL` dan koneksi database. Contoh bawaan memakai SQLite; buat berkas `database/database.sqlite` jika belum ada. Untuk MySQL, buat database kosong khusus Hadir dan isi `DB_CONNECTION=mysql`, host, port, database, username, dan password di `.env`.

```sh
php artisan key:generate
php artisan migrate
npm run build
php artisan serve
```

Untuk pengembangan frontend jalankan `npm run dev` pada terminal terpisah. Untuk notifikasi dan pekerjaan terjadwal:

```sh
php artisan queue:work --tries=3
php artisan schedule:work
```

Kamera dan geolokasi memerlukan HTTPS, kecuali pengecualian browser untuk localhost. Mengakses IP LAN lewat HTTP dari ponsel tidak setara dengan localhost.

### Data demo

`php artisan db:seed` menjalankan seeder peran, pengaturan, dan data contoh. Jalankan **hanya pada database demo kosong**, setelah memeriksa `database/seeders/DemoDataSeeder.php`. Jangan menjalankan seeder demo pada produksi. Kredensial contoh pada seeder bukan akun produksi.

## Pemeriksaan kualitas

```sh
composer test
composer lint
npm run lint
npm run typecheck
npm run build
```

Tes PHP menggunakan SQLite dalam memori sesuai `phpunit.xml`; jangan menggantinya dengan database operasional. Tes otomatis tidak menggantikan pengujian kamera/GPS pada ponsel nyata, uji beban, atau uji pemulihan cadangan.

## Batas produk

- GPS, selfie, perangkat, dan QR adalah bukti untuk ditinjau, bukan jaminan identitas atau anti-pemalsuan lokasi.
- PWA tidak memiliki attestation perangkat atau deteksi mock location native.
- Payroll terbatas tidak menghitung PPh 21, BPJS, THR, atau mengirim transfer bank.
- Status checklist belum menjadi bukti fitur siap produksi; lihat hasil tes dan kriteria penerimaan.
- Jangan mempublikasikan `.env`, storage privat, log, atau cadangan.

Panduan rilis: [docs/DEPLOYMENT.md](docs/DEPLOYMENT.md).
