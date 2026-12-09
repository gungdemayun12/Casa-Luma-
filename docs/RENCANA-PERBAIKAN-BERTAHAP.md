# Rencana perbaikan bertahap

## Konteks yang dikonfirmasi pengguna
- Aplikasi digunakan oleh satu perusahaan.
- Setiap role memiliki kewenangan tersendiri; single-company tidak menghapus pembatasan akses per karyawan/tim/aksi.
- Perbaikan dilakukan satu tahap, diuji, dan dilaporkan sebelum melanjutkan tahap berikutnya.
- Jangan mereset database atau mengubah payroll operasional untuk menguji perbaikan.

## Tahapan
1. **Perhitungan payroll (selesai untuk temuan tahap 1; 161 tes / 1.166 assertions lulus)**: lembur dari hasil absensi aktual, kasus nol hari hak kerja, konsistensi rate tunjangan, regresi nominal.
2. **Koreksi absensi (selesai untuk temuan tahap 2; 175 tes / 1.228 assertions lulus)**: kontrak format jam, tanggal kerja, timezone dan shift lintas malam. Ditambahkan 14 tes koreksi (62 assertions), termasuk approval dengan punch UTC yang sudah ada. Belum dilakukan pengujian browser/perangkat atau MySQL.
3. **Hak akses dan menu per role (selesai tahap 3; 223 tes / 1.631 assertions lulus)**: slip pribadi hanya setelah rilis, schedule policy/bulk, perlindungan akun istimewa, data rekening, permission endpoint dan menu. Ditambahkan RoleNavigationTest, guard role HR/auditor, dashboard auditor read-only, matriks hak akses `/settings/access` (khusus super admin), dan penamaan menu yang dibakukan. Matriks seed dibuat eksplisit per role; sebelumnya HR menerima `settings.manage`, `audit.view`, dan `device.view` secara tidak sengaja. Sidebar hanya menampilkan menu yang benar-benar bisa dibuka (`canOpenNavItem`). Penyempurnaan lanjutan: peta permission browser diambil dari `RoleGuard::effectivePermissions()` (satu sumber aturan), `device.view.any` memisahkan register perangkat perusahaan dari perangkat sendiri (manajer sebelumnya melihat perangkat seluruh tim), izin swalayan dibuang dari akun tanpa profil karyawan, dan label menu mengikuti cakupan ("Data tim" untuk manajer). Konkurensi diuji pada SQLite (compare-and-set); kontensi row-lock MySQL belum diuji.
4. **Workflow dan konkurensi (selesai; 231 tes lulus di SQLite, 233 di MySQL)**:
   - **Persetujuan bersamaan** (cuti, lembur, koreksi, tukar shift): semua keputusan memakai `StatusTransition` — reload baris dengan `lockForUpdate` di dalam transaksi, lalu `UPDATE` bersyarat sebagai compare-and-set. Efek samping (perhitungan ulang absensi, penyesuaian koreksi, penukaran jadwal) berjalan **di dalam** transaksi, sehingga keputusan yang kalah tidak meninggalkan jejak. Notifikasi hanya dikirim setelah transisi benar-benar menang.
   - **Bukti MySQL nyata**: `RealConcurrencyMysqlTest` menjalankan dua proses PHP terpisah yang menabrak baris yang sama di MySQL 8.0. Hasil: tepat satu pemenang, efek samping berjalan sekali. Tes dilewati otomatis di SQLite.
   - **Tukar shift diperketat**: swap yang sudah `approved` tidak dapat ditolak lewat aksi biasa (tersedia alur `revoke` khusus yang mengembalikan jadwal dan menghitung ulang absensi); satu jadwal tidak boleh terlibat dua pengajuan aktif termasuk pasangan terbalik; kedua peserta wajib punya departemen; persetujuan **tidak** menerbitkan draf (dicek ulang di dalam kunci) dan tidak mengubah metadata publikasi; pembatalan swap yang disetujui membutuhkan `shift_swap.approve` + `schedule.publish` serta menolak periode terkunci.
   - Tes: `ShiftSwapRulesTest` (8 tes) dan `RealConcurrencyMysqlTest` (2 tes paralel). Perintah MySQL: `DB_CONNECTION=mysql DB_DATABASE=hadir_testing php artisan test`.
5. **Operasional**: scheduler, penanganan kegagalan penyimpanan, retensi foto, keselarasan dokumentasi notifikasi.
6. **Verifikasi kesiapan**: regresi penuh, browser tiap role, GPS/kamera/QR perangkat nyata, export/slip dan nominal payroll, pengujian MySQL terisolasi, checklist deployment dan backup.

## Kriteria kelulusan tiap tahap
- Bug direproduksi dengan tes regresi atau bukti terukur.
- Perbaikan terbatas pada area tahap terkait dan mengikuti struktur proyek.
- Tes terisolasi menggunakan database testing; tidak memakai data operasional.
- Tes regresi lulus; keterbatasan dan temuan lanjutan dicatat.
- Status siap produksi tidak disimpulkan hanya dari kelulusan unit/feature tests.

## Kebijakan yang masih perlu diputuskan pada tahap terkait
- Auditor: boleh export audit atau hanya membaca? Implementasi sekarang mengizinkan export audit.
- Nomor rekening bawahan: apakah manager berhak melihat? Default aman adalah pemilik dan petugas payroll berwenang.
- Pembatalan swap yang sudah disetujui: perlu alur reversal khusus jika diperbolehkan.

## Catatan payroll lama
Perbaikan kalkulator tidak otomatis merevisi payroll yang sudah tersimpan/disetujui. Payroll lama perlu rekonsiliasi terpisah dengan persetujuan pengguna; jangan mengubah bukti transaksi historis secara diam-diam.
