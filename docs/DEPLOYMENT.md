# Checklist rilis dan operasi Hadir

Dokumen ini adalah prosedur yang harus dijalankan, **bukan bukti deploy atau pemulihan telah berhasil**.

## Sebelum rilis

- [ ] Seluruh tes, Pint, ESLint, typecheck, dan build lulus.
- [ ] Temuan keamanan kritis/tinggi ditutup dan tes regresi lulus.
- [ ] Uji browser 360, 768, dan 1440 px, tema terang/gelap, serta kamera/GPS ponsel nyata.
- [ ] Uji offline, sinkronisasi, QR kedaluwarsa, dan pencabutan perangkat.
- [ ] Uji beban sesuai PRD dan catat p95 aktual.
- [ ] Uji MySQL/MariaDB staging, tidak hanya SQLite untuk tes.
- [ ] Tentukan pemilik operasi dan kontak insiden nyata, di luar repositori publik.

## Konfigurasi server

Gunakan PHP-FPM 8.3, Nginx, MySQL 8 atau MariaDB 11. Document root wajib menunjuk ke `public/`, bukan root proyek. Tolak akses dotfile dan jangan membuat alias publik ke `storage/app/private`.

Atur rahasia di lingkungan server:

- `APP_ENV=production`, `APP_DEBUG=false`, `APP_URL=https://domain-anda`.
- `SESSION_SECURE_COOKIE=true`, `SESSION_HTTP_ONLY=true`, `SESSION_SAME_SITE=lax`, `SESSION_ENCRYPT=true`.
- Database aplikasi bukan root; akun migrasi dan cadangan terpisah.
- SMTP nyata, SPF/DKIM/DMARC, storage privat, trusted proxy sesuai jaringan.
- HTTPS dan TLS >= 1.2; aktifkan HSTS hanya setelah domain dan HTTPS terverifikasi.
- Simpan APP_KEY secara aman. Jangan menghasilkan APP_KEY baru pada deploy rutin: data terenkripsi lama memerlukannya.

## Deploy

Cadangkan database dan storage terlebih dahulu. Jangan memakai `migrate:fresh` di staging berisi data atau produksi.

```sh
composer install --no-dev --optimize-autoloader
npm ci
npm run build
php artisan migrate --force
php artisan config:cache
php artisan route:cache
php artisan view:cache
php artisan queue:restart
```

Supervisor harus menjaga proses `php artisan queue:work --sleep=3 --tries=3 --timeout=120` tetap berjalan dengan working directory proyek dan user non-root. Konfigurasikan restart otomatis dan log terproteksi. Cron menjalankan `php artisan schedule:run` setiap menit. Jangan menjalankan beberapa scheduler tanpa konfigurasi lock yang sesuai.

## Smoke test

- [ ] Login setiap peran; akun nonaktif ditolak.
- [ ] Admin wajib menyelesaikan MFA sebelum akses data atau mutasi pengaturan.
- [ ] Manager tidak dapat mengakses karyawan di luar tim.
- [ ] Punch diterima dengan bukti sah; replay tidak membuat duplikasi.
- [ ] Koreksi/cuti/lembur tidak mengubah periode terkunci.
- [ ] Payroll hanya dibuat dari periode terkunci, pembuat tidak menyetujui sendiri.
- [ ] Selfie tidak dapat diakses lewat URL publik atau akun tanpa izin.
- [ ] Notifikasi masuk antrean dan terkirim lewat kanal yang dipilih.
- [ ] Periksa header, cookie, CSP, dan respons galat tanpa stack trace.
- [ ] `php artisan audit:verify` berhasil.

## Cadangan dan latihan pemulihan

Implementasi backup otomatis terenkripsi dan penyimpanan terpisah masih harus diverifikasi sebelum rilis. Kebijakan: cadangan database dan storage harian, enkripsi AES-256, retensi 30 hari, kunci disimpan terpisah. Jangan menyimpan password dalam argumen shell atau log.

1. Catat waktu snapshot database dan storage, versi aplikasi/migrasi, dan checksum arsip.
2. Enkripsi arsip memakai fasilitas backup yang dikelola operator dan salin ke lokasi terpisah dengan akses terbatas.
3. Siapkan lingkungan pemulihan terisolasi, tanpa email keluar dan tanpa scheduler aktif.
4. Verifikasi checksum, dekripsi dengan akses terkontrol, pulihkan database dan berkas privat.
5. Gunakan versi aplikasi serta APP_KEY yang cocok; periksa login, data absensi, payroll, akses berkas, dan rantai audit.
6. Catat waktu mulai/selesai, snapshot terakhir yang dapat dipulihkan, hasil pemeriksaan, dan kegagalan.
7. Bandingkan dengan target RPO 24 jam dan RTO 4 jam; jangan memberi status lulus tanpa hasil pengukuran.

## Respons insiden

Hentikan dampak, cabut sesi/perangkat dan nonaktifkan akun terdampak melalui jalur administratif yang sah. Simpan log audit, log aplikasi, dan snapshot sebagai bukti dengan akses terbatas. Rotasi rahasia yang terdampak setelah menilai dampaknya terhadap data terenkripsi. Jangan menghapus bukti atau menjalankan perbaikan destruktif pada database produksi. Catat kronologi, penanggung jawab, dampak, pemulihan, dan tindakan pencegahan. Kewajiban pemberitahuan data pribadi harus dikaji pihak yang berwenang.
