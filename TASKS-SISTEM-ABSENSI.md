# TASKS: Implementasi Hadir

Backlog teknis untuk membangun sistem absensi sesuai `PRD-SISTEM-ABSENSI.md`.

## Cara memakai dokumen ini

1. Berikan PRD dan dokumen ini kepada agen AI.
2. Kerjakan satu fase sampai selesai sebelum pindah fase.
3. Jangan menandai tugas selesai sebelum kriteria di akhir fase terpenuhi.
4. Setiap fase diakhiri dengan build, lint, dan tes yang lulus.

## Aturan untuk agen AI

Aturan berikut wajib dipatuhi pada setiap sesi.

- Baca PRD bagian 7 sebelum menulis kode aturan absensi.
- Jangan menambah fitur di luar fase yang sedang dikerjakan.
- Jangan mengubah aturan bisnis tanpa memperbarui PRD.
- Semua perhitungan waktu memakai zona waktu perusahaan dari pengaturan.
- Jangan menyimpan rahasia di repo. Gunakan `.env` dan `.env.example`.
- Jangan memakai data pribadi nyata pada seeder.
- Jangan mengklaim fitur keamanan yang belum diimplementasikan.
- Jangan memeriksa izin hanya di UI. Gunakan middleware, FormRequest, Policy, dan query scope.
- Jangan menulis input pengguna langsung ke query, HTML, atau nama berkas.
- Tulis tes untuk setiap aturan baru sebelum melanjutkan.
- Jalankan `composer test`, `npm run lint`, `npm run build` sebelum menutup fase.
- Jika ada ambiguitas, pilih default dari bagian 20 PRD dan catat di ringkasan perubahan.

## Definisi selesai global

Sebuah tugas dianggap selesai jika:

- Kode berjalan, bukan hanya tertulis.
- Ada tes otomatis untuk perilaku penting.
- Tidak ada error TypeScript, ESLint, atau Pint.
- Tidak ada `console.log`, `dd()`, atau `dump()` yang tertinggal.
- Migrasi dapat dijalankan ulang dari database kosong.
- Tampilan diuji pada lebar 360 px, 768 px, dan 1440 px.
- Tema terang dan gelap sama-sama terbaca.
- Tidak ada teks bahasa Inggris yang belum diterjemahkan pada antarmuka utama.
- Setiap route baru memiliki policy dan tes izin.
- Tidak ada data sensitif di log, pesan galat, atau respons API.
- Perubahan penting tercatat di audit log.

---

## Fase 0: Persiapan

**Tujuan:** repo bersih, alat kerja siap, CI berjalan.

- [ ] **T0.1 Scaffold proyek**
  - Buat proyek Laravel 12 baru.
  - Pasang starter kit React, Inertia, TypeScript, dan Tailwind 4.
  - Pastikan halaman awal bisa dibuka.
  - Kriteria: `npm run build` dan `php artisan test` lulus.

- [ ] **T0.2 Konfigurasi dasar**
  - Atur koneksi MySQL, nama aplikasi, zona waktu `Asia/Makassar`, dan locale `id`.
  - Siapkan `.env.example` tanpa rahasia.
  - Aktifkan HTTPS di lingkungan lokal jika memungkinkan.

- [ ] **T0.3 Alat kualitas kode**
  - Pasang Laravel Pint, ESLint, Prettier, dan TypeScript strict.
  - Tambahkan script `lint`, `format`, `typecheck`, `test`, dan `build`.

- [ ] **T0.4 CI**
  - Buat workflow GitHub Actions.
  - Jalankan migrasi, tes, lint, typecheck, dan build.
  - Gagalkan pipeline jika ada peringatan TypeScript.

- [ ] **T0.5 Konvensi**
  - Tentukan format commit, nama branch, dan struktur folder sesuai PRD 8.3.
  - Tulis `CONTRIBUTING.md` singkat.

- [ ] **T0.6 README awal**
  - Jelaskan tujuan produk, stack, cara setup, dan cara menjalankan tes.

**Kriteria fase:** repo baru bisa di-clone, di-setup, dan lulus CI.

---

## Fase 1: Fondasi data, autentikasi, dan kerangka UI

**Tujuan:** pengguna bisa login, peran bekerja, dan kerangka tampilan siap.

- [ ] **T1.1 Migrasi perusahaan dan pengaturan**
  - Tabel `companies` dan `settings`.
  - Seeder satu perusahaan dengan zona waktu `Asia/Makassar`.
  - Helper `Setting::get()` dan `Setting::set()` dengan cache.

- [ ] **T1.2 Peran dan izin**
  - Pasang Spatie Permission.
  - Seed peran: super_admin, hr_admin, manager, employee, auditor.
  - Seed seluruh izin dari PRD 5.3, bukan hanya nama peran.
  - Petakan izin ke peran sesuai matriks PRD 5.3.
  - Cache izin dibersihkan saat peran atau izin berubah.
  - Larangan menghapus Super Admin terakhir.
  - Tes matriks izin untuk kelima peran.

- [ ] **T1.3 Model pengguna dan karyawan**
  - Perluas `users` dengan status aktif dan verifikasi.
  - Tabel `employees` dan model dengan relasi.
  - Factory untuk setiap model.

- [ ] **T1.4 Halaman masuk**
  - Halaman login dengan email dan kata sandi.
  - Lupa kata sandi melalui email dengan token sekali pakai 60 menit.
  - Throttle 5 percobaan per menit dan kunci sementara setelah 10 kegagalan.
  - Pesan gagal login umum, tidak membocorkan email terdaftar.
  - Regenerasi ID sesi setelah login dan logout.
  - Akun nonaktif ditolak dengan pesan jelas.
  - Email harus terverifikasi sebelum akun aktif.

- [ ] **T1.5 Kerangka aplikasi**
  - Layout sidebar, header, breadcrumb, dan menu pengguna.
  - Sidebar mengikuti izin, bukan peran yang ditulis manual.
  - Navigasi mobile berupa sheet dengan tombol, Escape, dan fokus kembali.
  - Toggle tema terang dan gelap, tersimpan di localStorage.

- [ ] **T1.6 Komponen dasar**
  - Button, Input, Select, Combobox, Checkbox, Radio, Textarea.
  - Card, Badge, Dialog, Sheet, Tooltip, Toast.
  - Tabel dengan header lengket, sort, dan paginasi.
  - State kosong, memuat, dan gagal untuk setiap pola data.
  - Semua target sentuh minimal 44 px.

- [ ] **T1.7 Kebijakan akses**
  - Policy untuk setiap model.
  - Query scope untuk diri sendiri, tim, dan perusahaan.
  - Manager hanya melihat tim sendiri melalui relasi `manager_id`.
  - Objek di luar cakupan mengembalikan `404`.
  - `employee_id` pada pengajuan diambil dari pengguna login, bukan dari body.
  - Larangan menyetujui pengajuan sendiri.
  - Super Admin tidak dapat punch atas nama karyawan.
  - Tes izin untuk setiap peran dan tes IDOR untuk setiap resource.
  - Resource menyembunyikan gaji dan field sensitif dari peran yang tidak berhak.

- [ ] **T1.8 Log audit dasar**
  - Tabel `audit_logs` dengan aktor, aksi, subjek, nilai sebelum dan sesudah, IP, user agent, dan ID permintaan.
  - Kolom `previous_hash` dan `entry_hash` untuk rantai integritas.
  - Observer untuk model penting.
  - Tidak ada endpoint ubah atau hapus.
  - Halaman daftar log dengan filter aktor, aksi, dan tanggal.
  - Nilai sensitif disunting sebelum disimpan.

- [ ] **T1.9 Utilitas waktu**
  - Helper konversi UTC ke zona perusahaan dan sebaliknya.
  - Format tanggal dan jam Indonesia.
  - Tes untuk shift lintas tengah malam.

- [ ] **T1.10 Halaman profil**
  - Ubah nama, email, dan kata sandi.
  - Ubah kata sandi memerlukan kata sandi lama.
  - Setelah kata sandi diubah, sesi lain diakhiri.

- [ ] **T1.11 Sesi dan kata sandi**
  - Kebijakan kata sandi minimal 12 karakter dan maksimal 128.
  - Hash Argon2id bila tersedia, jika tidak bcrypt dengan cost layak.
  - Cookie `HttpOnly`, `Secure`, dan `SameSite=Lax`.
  - Sesi admin kedaluwarsa setelah 30 menit tidak aktif, sesi karyawan 8 jam.
  - Batas absolut 12 jam untuk admin.
  - Logout semua perangkat untuk peran istimewa.
  - Tes sesi berakhir setelah tidak aktif, logout, dan perubahan kata sandi.

**Kriteria fase:** login berfungsi, lima peran punya menu berbeda, layout responsif, tes izin lulus.

---

## Fase 2: Master data

**Tujuan:** data organisasi lengkap sebelum menyentuh absensi.

- [ ] **T2.1 Departemen**
  - CRUD dengan pencarian dan paginasi.
  - Tidak bisa dihapus jika masih memiliki karyawan.

- [ ] **T2.2 Jabatan**
  - CRUD dengan relasi opsional ke departemen.

- [ ] **T2.3 Lokasi kerja**
  - CRUD dengan peta Leaflet dan OpenStreetMap.
  - Pilih titik dengan klik peta, slider radius, pratinjau lingkaran.
  - Radius per lokasi, bawaan 150 meter, diizinkan 25 sampai 1.000 meter.
  - Peringatan saat radius di bawah 50 meter.
  - Validasi latitude dan longitude.
  - Perubahan radius masuk audit log dan berlaku untuk punch berikutnya.
  - Nonaktifkan lokasi tanpa menghapus riwayat.

- [ ] **T2.4 Karyawan**
  - CRUD dengan kode unik otomatis.
  - Field: nama, email, kode, departemen, jabatan, lokasi, atasan, tanggal masuk, status.
  - Filter departemen, lokasi, dan status.
  - Undangan akun melalui email atau kata sandi sementara.

- [ ] **T2.5 Detail karyawan**
  - Ringkasan profil, perangkat terdaftar, jadwal terdekat, dan riwayat singkat.
  - Cabut perangkat dari halaman ini.

- [ ] **T2.6 Seeder master data**
  - 5 departemen, 12 jabatan, 3 lokasi, 120 karyawan.
  - Akun demo untuk setiap peran.

- [ ] **T2.7 Tes**
  - CRUD, izin, validasi, dan paginasi.

**Kriteria fase:** data organisasi dapat dikelola penuh dari web.

---

## Fase 3: Shift dan jadwal

**Tujuan:** jadwal dapat disusun, diterbitkan, dan bebas konflik.

- [ ] **T3.1 Shift**
  - CRUD shift: nama, jam mulai, jam selesai, lintas hari, istirahat, toleransi, warna.
  - Deteksi otomatis `crosses_midnight` dari jam.
  - Pratinjau bentang waktu memakai motif rel waktu.

- [ ] **T3.2 Model jadwal**
  - Tabel `schedules` dengan indeks unik karyawan dan tanggal.
  - Status draf dan terbit.

- [ ] **T3.3 Papan jadwal**
  - Kisi mingguan, karyawan di baris, hari di kolom.
  - Pilih shift dari sel, seret untuk memindahkan.
  - Filter departemen dan lokasi.
  - Navigasi minggu sebelumnya dan berikutnya.

- [ ] **T3.4 Operasi massal**
  - Terapkan shift ke beberapa karyawan sekaligus.
  - Salin jadwal dari minggu sebelumnya.
  - Hapus jadwal dengan konfirmasi.

- [ ] **T3.5 Deteksi konflik**
  - Satu karyawan satu shift per hari.
  - Istirahat minimum 8 jam antar shift.
  - Peringatan, bukan blokir, untuk konflik ringan.
  - Blokir untuk shift ganda pada tanggal yang sama.

- [ ] **T3.6 Penerbitan**
  - Terbitkan jadwal per rentang.
  - Jadwal terbit tidak dapat diubah tanpa membatalkan penerbitan.
  - Catat aktor dan waktu penerbitan.

- [ ] **T3.7 Tes**
  - Konflik, istirahat minimum, shift lintas hari, izin.

**Kriteria fase:** HR dapat menyusun jadwal dua minggu ke depan tanpa konflik.

---

## Fase 4: Mesin aturan absensi

**Tujuan:** inti perhitungan selesai dan teruji sebelum ada UI absensi.

- [ ] **T4.1 Enum**
  - `AttendanceStatus`, `PunchType`, `TrustLevel`, `CorrectionStatus`, `CorrectionType`.

- [ ] **T4.2 Pemetaan punch**
  - Implementasi `MapPunchToSchedule` sesuai PRD 7.2.
  - Tangani punch tanpa jadwal sebagai `off_schedule`.

- [ ] **T4.3 Perhitungan harian**
  - Implementasi `CalculateDailyAttendance` sesuai PRD 7.3.
  - Dukung beberapa pasangan masuk dan keluar.
  - Dukung pengurangan istirahat.
  - Kembalikan objek nilai, bukan array bebas.

- [ ] **T4.4 Geofence**
  - Implementasi haversine.
  - Evaluasi radius per lokasi dan akurasi.
  - Kembalikan jarak, status, dan alasan.

- [ ] **T4.5 Risiko**
  - Implementasi `EvaluateRisk` dengan tabel penanda PRD 7.7.
  - Hitung `trust_level`.
  - Penanda disimpan sebagai array.

- [ ] **T4.6 Status harian**
  - Prioritas: holiday, day_off, on_leave, absent, late, present.
  - Tambahkan penanda tanpa mengubah status.

- [ ] **T4.7 Unit test mesin aturan**
  - Minimal 60 kasus, termasuk:
    - tepat waktu, telat 1 menit, telat melewati toleransi.
    - pulang cepat dan lembur.
    - shift 23:00 sampai 07:00.
    - punch ganda.
    - punch tanpa keluar.
    - istirahat lebih dari 6 jam.
    - akurasi buruk dan di luar radius.
    - punch di dua jadwal yang berdekatan.

- [ ] **T4.8 Penandaan tidak hadir**
  - Command terjadwal menandai `absent` setelah batas tidak hadir.
  - Tidak menandai karyawan dengan cuti atau hari libur.

- [ ] **T4.9 Hitung ulang**
  - Command `attendance:recalculate --from --to`.
  - Aman dijalankan berulang.

**Kriteria fase:** seluruh unit test mesin aturan lulus dan tidak ada logika waktu di controller.

---

## Fase 5: Punch, PWA, kamera, dan offline

**Tujuan:** karyawan dapat absen dari ponsel dengan bukti yang valid.

- [ ] **T5.1 Perangkat**
  - Registrasi perangkat, hash token, batas 2 perangkat.
  - Pencabutan oleh HR dan oleh karyawan sendiri.
  - Penanda `unregistered_device`.

- [ ] **T5.2 Endpoint punch**
  - Validasi tipe, waktu, koordinat, akurasi, selfie, dan perangkat.
  - Terapkan idempotensi dan indeks unik.
  - Simpan percobaan yang ditolak.
  - Kode kesalahan sesuai PRD 10.3.

- [ ] **T5.3 Penyimpanan selfie**
  - Kompres ke lebar maksimum 1280 px.
  - Simpan di disk privat.
  - Hitung hash untuk deteksi duplikat.
  - Signed URL berumur 10 menit.

- [ ] **T5.4 Batas laju**
  - 12 punch per menit per karyawan.
  - 5 login per menit.
  - Respons 429 dengan waktu tunggu.

- [ ] **T5.5 PWA**
  - Manifest, ikon, service worker, halaman offline.
  - Instalabel di Android dan iOS.
  - Cache aset inti saja, bukan data absensi.

- [ ] **T5.6 Kerangka ponsel**
  - Route `/m` dengan layout khusus ponsel.
  - Navigasi bawah empat tab.
  - Aman terhadap safe area.

- [ ] **T5.7 Beranda ponsel**
  - Shift hari ini, hitung mundur, status punch.
  - Tombol absen besar dan jelas.
  - Status koneksi.

- [ ] **T5.8 Alur absen**
  - Kamera depan, pratinjau, ambil ulang.
  - Ambil lokasi, tampilkan akurasi dan jarak.
  - Tolak kirim jika akurasi buruk, dengan penjelasan.
  - Layar berhasil dan layar gagal yang spesifik.

- [ ] **T5.9 Antrean offline**
  - Simpan punch di IndexedDB dengan kunci idempotensi.
  - Sinkronkan saat koneksi kembali dan saat aplikasi dibuka.
  - Tampilkan status menunggu, terkirim, dan ditolak.
  - Batas 10 punch atau 24 jam.

- [ ] **T5.10 Riwayat, jadwal, profil**
  - Riwayat bulanan dengan status dan menit telat.
  - Kalender jadwal.
  - Profil dan daftar perangkat.

- [ ] **T5.11 Bukti QR lokasi**
  - Tabel `location_proof_tokens` dengan token acak, hash, HMAC, dan masa berlaku 30 detik.
  - Halaman layar QR per lokasi yang memperbarui token otomatis.
  - Pemindai QR di aplikasi ponsel.
  - Tolak token kedaluwarsa, token dipakai ulang, dan tanda tangan tidak valid.
  - Mode lokasi: `gps_only`, `gps_and_qr`, `gps_qr_and_wifi`.

- [ ] **T5.12 Jam server dan tanda tangan**
  - Tolak punch jika selisih jam perangkat lebih dari 5 menit.
  - Tanda tangan payload memakai token perangkat.
  - Simpan `clock_skew_seconds` dan hasil verifikasi tanda tangan.
  - Uji payload yang diubah dan jam yang dimundurkan.

- [ ] **T5.13 Bukti WiFi opsional**
  - Cocokkan SSID atau BSSID yang terdaftar pada lokasi.
  - Hanya aktif jika mode lokasi memintanya.
  - Tandai `wifi_mismatch` tanpa memblokir pada mode longgar.

- [ ] **T5.14 Tes**
  - Punch berhasil, ditolak, idempoten, dan perangkat tidak dikenal.
  - QR kedaluwarsa, QR dipakai ulang, dan jam menyimpang.
  - Sinkronisasi antrean.

**Kriteria fase:** absen berhasil di ponsel nyata, termasuk saat offline lalu online, dan punch di luar radius atau tanpa QR pada mode ketat ditolak.

---

## Fase 6: Koreksi, cuti, dan hari libur

- [ ] **T6.1 Koreksi: pengajuan**
  - Formulir dengan jenis, waktu yang diminta, alasan, dan lampiran.
  - Batas 7 hari.
  - Cegah pengajuan ganda untuk hari yang sama.

- [ ] **T6.2 Koreksi: persetujuan**
  - Kotak masuk dengan tampilan selisih nilai lama dan baru.
  - Setujui atau tolak dengan catatan wajib saat menolak.
  - Tampilkan riwayat keputusan.

- [ ] **T6.3 Koreksi: penerapan**
  - Adjustment tanpa menimpa punch asli.
  - Hitung ulang hari terkait.
  - Audit log lengkap.

- [ ] **T6.4 Cuti**
  - CRUD jenis cuti.
  - Pengajuan, persetujuan, penolakan.
  - Hari terkait otomatis `on_leave`.
  - Kalender tim.

- [ ] **T6.5 Hari libur**
  - CRUD libur nasional dan perusahaan.
  - Impor CSV opsional.
  - Libur mengalahkan status lain.

- [ ] **T6.6 Integrasi hitung ulang**
  - Persetujuan cuti dan koreksi memicu recalculate.
  - Antrean agar tidak memblokir request.

- [ ] **T6.7 Lembur**
  - Pengajuan lembur dengan alasan dan perkiraan durasi.
  - Persetujuan Manager atau HR.
  - Klasifikasi hari kerja, hari libur, dan hari istirahat.
  - Minimum 30 menit.
  - Lembur belum disetujui tampil sebagai usulan.

- [ ] **T6.8 Tukar shift**
  - Pengajuan dengan shift asal, shift tujuan, rekan, dan alasan.
  - Persetujuan rekan, lalu atasan.
  - Pemeriksaan konflik dan istirahat minimum.
  - Tolak otomatis jika kurang dari 24 jam sebelum shift.
  - Tukar jadwal dan catat audit.

- [ ] **T6.9 Tes**
  - Alur koreksi penuh, cuti, libur, lembur, dan tukar shift.
  - Izin untuk setiap peran.

**Kriteria fase:** satu koreksi, satu cuti, satu lembur, dan satu tukar shift dapat diproses dari pengajuan sampai rekap berubah.

---

## Fase 7: Dashboard, laporan, dan ekspor

- [ ] **T7.1 Dashboard per peran**
  - Dashboard karyawan: kartu shift dan hitung mundur, status hari ini, ringkasan minggu, daftar tindakan, slip terbaru.
  - Dashboard Manager: papan tim, cakupan per shift, pengajuan menunggu, kejanggalan tim, tren tujuh hari.
  - Dashboard HR: papan hari ini, antrean pengecualian, kesiapan periode, status lokasi, tren 30 hari, kesiapan payroll.
  - Dashboard Super Admin: kesehatan antrean, anomali perangkat, audit terbaru, status integrasi.
  - Setiap angka dapat diklik menuju daftar terfilter.
  - Batas data per peran ditegakkan di query.
  - Jam besar dengan zona waktu, angka `tabular-nums`, dan waktu pembaruan terakhir.
  - Keadaan kosong, memuat, galat, dan izin untuk setiap blok.

- [ ] **T7.2 Antrean pengecualian**
  - Punch dengan trust `review` atau `blocked`.
  - Punch di luar jadwal.
  - Hari tanpa punch keluar.
  - Aksi: periksa, minta koreksi, tandai selesai.

- [ ] **T7.3 Papan absensi**
  - Kolom karyawan, departemen, shift, masuk, keluar, telat, lembur, status, aksi.
  - Urutan bawaan: belum absen, `blocked`, `review`, telat, sisanya.
  - Filter tanggal, departemen, lokasi, shift, status, trust.
  - Pencarian nama dan kode dengan debounce.
  - Chip filter aktif, atur ulang, dan state tersimpan di URL.
  - Paginasi server 25 atau 50 baris.
  - Panel samping untuk detail tanpa meninggalkan halaman.
  - Aksi massal aman dan aksi destruktif satu per satu.
  - Polling 30 detik yang dijeda saat mengedit atau memfilter.
  - Tampilan daftar kartu di layar sempit.
  - Ekspor daftar.

- [ ] **T7.4 Detail absensi**
  - Kepala: identitas, tanggal kerja, shift, status, trust keseluruhan.
  - Garis waktu punch dengan motif rel waktu, termasuk istirahat dan lembur.
  - Peta titik absen, radius, dan jarak.
  - Selfie dengan overlay waktu dan koordinat, dimuat dari penyimpanan privat.
  - Panel bukti: akurasi, perangkat, token QR, selisih jam, tanda tangan.
  - Selisih jadwal dengan perhitungan yang terlihat.
  - Riwayat koreksi dan audit hari tersebut.
  - Nilai asli dan nilai setelah koreksi ditampilkan berdampingan.

- [ ] **T7.5 Keadaan antarmuka**
  - Komponen bersama untuk memuat, kosong, galat, izin ditolak, sesi kedaluwarsa, offline, dan data tertunda.
  - Kerangka memuat per bentuk konten, bukan spinner satu halaman.
  - Pesan galat yang dapat ditindaklanjuti dan kode kejadian.
  - Konfirmasi destruktif dengan akibat spesifik.
  - Uji E2E untuk setiap keadaan, bukan hanya alur bahagia.

- [ ] **T7.6 Laporan kehadiran**
  - Ringkasan per karyawan dan departemen.
  - Preset periode: hari ini, minggu ini, bulan ini, kustom.
  - Grafik tren dan distribusi status.

- [ ] **T7.7 Rekap payroll**
  - Kolom: kode, nama, departemen, hari kerja, hadir, telat menit, absen, cuti, lembur disetujui.
  - Ekspor CSV dan XLSX.
  - Hanya periode terkunci.

- [ ] **T7.8 Kunci periode**
  - Kunci dan buka kunci dengan alasan.
  - Blokir perubahan pada periode terkunci.
  - Audit log.

- [ ] **T7.9 Notifikasi**
  - Pengingat 30 menit sebelum shift.
  - Pemberitahuan hasil persetujuan koreksi, cuti, lembur, dan tukar shift.
  - Pemberitahuan punch ditolak atau menunggu sinkronisasi.
  - Pengingat HR untuk karyawan yang belum absen.
  - Saluran dalam aplikasi dan email, dengan preferensi per pengguna.

- [ ] **T7.10 Tes**
  - Query laporan, ekspor, kunci periode, izin, dan notifikasi.
  - Akses dashboard per peran dan batas data per peran.
  - Keadaan kosong, galat, dan izin ditolak.

**Kriteria fase:** HR dapat menghasilkan rekap payroll satu bulan dalam satu tindakan, dan pengingat shift terkirim.

---

## Fase 8: Keamanan, audit, dan operasi

**Tujuan:** menutup celah akses, memperkuat autentikasi dan sesi, serta menyiapkan operasi yang aman.

- [ ] **T8.1 Cakupan audit**
  - Login berhasil dan gagal, logout, perubahan kata sandi, perubahan peran dan izin.
  - CRUD karyawan, penerbitan jadwal, punch diterima dan ditolak.
  - Koreksi, cuti, lembur, tukar shift, payroll dibuat dan disetujui, revisi payroll.
  - Ekspor, pencabutan perangkat, perubahan pengaturan, kunci dan buka kunci periode, perubahan gaji, akses selfie oleh selain pemilik.
  - Rantai hash `previous_hash` dan `entry_hash` dihitung saat menyimpan.
  - Tidak ada endpoint ubah atau hapus log.
  - Filter dan ekspor audit untuk Auditor.

- [ ] **T8.2 Akses berkas**
  - Disk privat, signed URL 5 menit, policy per berkas.
  - Tolak akses langsung ke path storage.
  - Verifikasi MIME dari isi berkas, bukan ekstensi.
  - Re-encode gambar untuk membuang EXIF dan payload.
  - Batas 5 MB dan nama berkas acak.

- [ ] **T8.3 MFA dan aksi sensitif**
  - TOTP wajib untuk Super Admin, HR Admin, dan penyetuju payroll.
  - Opsional untuk Manager dan Karyawan.
  - Kode pemulihan sekali pakai, disimpan sebagai hash.
  - Konfirmasi ulang kata sandi atau TOTP untuk setujui payroll, ekspor payroll, buka kunci periode, ubah gaji, dan ubah peran.
  - Tes alur MFA dan pemulihan.

- [ ] **T8.4 Retensi dan pembersihan**
  - Command harian menghapus selfie melewati batas.
  - Data absensi tetap disimpan.
  - Retensi audit minimal 12 bulan.
  - Catat jumlah berkas dan baris yang dihapus.
  - Uji bahwa penghapusan tidak menghapus data yang masih dalam periode sengketa.

- [ ] **T8.5 Operasi dan pemantauan**
  - Konfigurasi queue worker dan scheduler.
  - Health check, error tracker, dan pemantauan antrean.
  - Peringatan login gagal berulang, ekspor payroll di luar jam kerja, buka kunci periode, dan lonjakan punch ditolak.
  - Dokumentasi pemulihan cadangan.
  - Log terstruktur tanpa data sensitif.
  - SPF, DKIM, dan DMARC untuk domain email notifikasi.

- [ ] **T8.6 Tinjauan keamanan**
  - Periksa mass assignment, IDOR, XSS, CSRF, rate limit, dan kebocoran query.
  - Periksa header keamanan, cookie, dan konfigurasi produksi.
  - Catat temuan dengan tingkat, perbaiki temuan kritis dan tinggi.
  - Jalankan ulang tes setelah perbaikan.

- [ ] **T8.7 Sesi dan cookie**
  - Regenerasi ID sesi setelah login, logout, dan perubahan peran.
  - Timeout tidak aktif dan batas absolut sesuai PRD 14.2.
  - Logout semua perangkat.
  - Menonaktifkan akun mengakhiri sesi dan mencabut token perangkat.
  - Tes session fixation dan cookie tanpa `HttpOnly` atau `Secure`.

- [ ] **T8.8 Header, CORS, dan proxy**
  - HSTS, CSP dengan nonce, `X-Content-Type-Options`, `Referrer-Policy`, dan `Permissions-Policy`.
  - `Cache-Control: no-store` untuk halaman sensitif.
  - CSRF pada semua permintaan tulis.
  - CORS hanya origin yang diizinkan, tanpa wildcard bersama kredensial.
  - Trusted proxy dikonfigurasi agar IP asli benar.
  - Uji header pada respons HTML, API, dan unduhan.

- [ ] **T8.9 Keamanan API dan perangkat**
  - Sanctum abilities dan masa berlaku token.
  - HMAC payload punch, timestamp, dan nonce.
  - Tolak replay dan permintaan di luar jendela 5 menit.
  - Rate limit per akun, perangkat, dan IP sesuai PRD 14.6.
  - Pencabutan perangkat langsung berlaku.
  - Resource mobile hanya mengembalikan field yang dibutuhkan.

- [ ] **T8.10 Rahasia dan dependensi**
  - `composer audit` dan `npm audit` di CI.
  - Pemindaian rahasia dengan gitleaks.
  - PHPStan atau Larastan di CI.
  - `APP_DEBUG=false` dan halaman galat generik di produksi.
  - Akun database dan storage dengan hak minimum.
  - Rahasia staging dan produksi terpisah.
  - Prosedur rotasi `APP_KEY` dan kunci lain.
  - Saluran pelaporan kerentanan dan tenggat perbaikan.
  - Branch utama dilindungi dan perubahan melalui pull request dengan tinjauan.

- [ ] **T8.11 Cadangan dan pemulihan**
  - Cadangan harian database dan storage, terenkripsi AES-256.
  - Disimpan di lokasi terpisah, retensi 30 hari.
  - Uji pemulihan di lingkungan terpisah.
  - Catat waktu pemulihan dan bandingkan dengan target RPO 24 jam dan RTO 4 jam.
  - Runbook berisi langkah dan kontak.

- [ ] **T8.12 Pemisahan tugas dan tinjauan akses**
  - Pembuat payroll tidak dapat menyetujui run yang sama.
  - Pengajuan sendiri tidak dapat disetujui sendiri.
  - Super Admin terakhir tidak dapat dihapus atau dinonaktifkan.
  - Perubahan peran dan izin masuk audit log dan mengakhiri sesi lain pengguna.
  - Ekspor tinjauan akses untuk Auditor.
  - Menonaktifkan karyawan mencabut akses dan perangkat.

- [ ] **T8.13 Respons insiden**
  - Tingkat insiden, pemilik, dan kontak darurat.
  - Langkah containment: cabut sesi, cabut token, nonaktifkan akun, putar kunci.
  - Penyimpanan bukti: audit log, log aplikasi, snapshot.
  - Template postmortem dan daftar tindakan.
  - Simulasi tabletop sekali sebelum rilis.

- [ ] **T8.14 Privasi dan permintaan data**
  - Pemberitahuan kamera, lokasi, dan perangkat sebelum absen pertama.
  - Persetujuan menyimpan versi teks dan waktu.
  - Klasifikasi data dan aturan akses sesuai PRD 14.7.
  - Alur permintaan akses dan koreksi data pribadi.
  - Daftar pihak ketiga pemroses data.
  - Penghapusan atau anonimisasi terjadwal.
  - Uji bahwa lokasi tidak diambil di luar aksi absen.

**Kriteria fase:** tidak ada akses data lintas karyawan tanpa izin, MFA aktif untuk peran istimewa, header dan sesi terverifikasi, audit tidak dapat diubah, dan uji pemulihan cadangan lulus.

---

## Fase 9: Kualitas dan data demo

- [ ] **T9.1 Seeder demo lengkap**
  - 3 bulan riwayat dengan variasi keadaan.
  - 8 koreksi, 12 cuti, 12 hari libur.
  - Satu shift lintas tengah malam.
  - Punch di luar radius dan perangkat asing.

- [ ] **T9.2 E2E Playwright**
  - Login, absen, riwayat.
  - Koreksi dan persetujuan.
  - Jadwal, penerbitan, laporan.
  - Tema terang dan gelap.

- [ ] **T9.3 Aksesibilitas**
  - Kontras AA, fokus terlihat, label form, urutan tab.
  - Uji zoom 200 persen.

- [ ] **T9.4 Performa**
  - Indeks sesuai PRD 9.2.
  - Eager loading pada query daftar.
  - Paginasi server.
  - Ukur dan catat waktu muat.

- [ ] **T9.5 Responsif dan tema**
  - 360, 768, 1024, 1440 px.
  - Tidak ada overflow horizontal.
  - Kedua tema terbaca.

- [ ] **T9.6 Tinjauan teks**
  - Tidak ada teks placeholder.
  - Tidak ada klaim keamanan berlebihan.
  - Istilah konsisten: masuk, pulang, telat, cuti, lembur.

- [ ] **T9.7 Uji beban**
  - 2.000 karyawan dan 60.000 punch per bulan pada data uji.
  - 1.000 punch dalam 10 menit dengan waktu respons p95 di bawah 300 ms.
  - Catat hasil, bukan hanya status lulus.

**Kriteria fase:** seluruh tes lulus, uji beban tercatat, dan demo dapat dijalankan tanpa data palsu yang menyesatkan.

---

## Fase 10: Deploy dan dokumentasi

- [ ] **T10.1 Server**
  - VPS, Nginx, PHP-FPM, MySQL, HTTPS.

- [ ] **T10.2 Worker dan scheduler**
  - Supervisor untuk queue.
  - Cron untuk scheduler.

- [ ] **T10.3 Storage**
  - Disk privat, izin folder, signed URL di produksi.

- [ ] **T10.4 Cadangan**
  - Backup harian database dan berkas.
  - Uji pemulihan.

- [ ] **T10.5 Staging**
  - Data demo, akses terbatas.

- [ ] **T10.6 Produksi**
  - Migrasi aman, cache config, optimasi autoload.
  - Smoke test setelah deploy.

- [ ] **T10.7 Dokumentasi**
  - Setup lokal, aturan absensi, panduan HR, panduan karyawan.
  - Skrip demo lima menit.
  - Ringkasan portofolio dengan batasan yang jujur.

- [ ] **T10.8 Materi portofolio**
  - Tangkapan layar dashboard, papan absensi, detail, dan ponsel.
  - Satu diagram alur.
  - Catatan teknis: aturan waktu, idempotensi, offline, audit.

- [ ] **T10.9 Persetujuan dan privasi**
  - Halaman pemberitahuan kamera dan lokasi sebelum absen pertama.
  - Kebijakan retensi dan penghapusan data.
  - Halaman akses data pribadi karyawan.
  - Teks persetujuan disimpan bersama waktu persetujuan.

**Kriteria fase:** aplikasi dapat diakses, diuji, dan didemokan.

---

## Fase 11 opsional: Aplikasi Flutter

Kerjakan hanya setelah MVP stabil.

- [ ] **T11.1 Scaffold Flutter** dengan Riverpod, Dio, go_router.
- [ ] **T11.2 Login dan penyimpanan token aman.**
- [ ] **T11.3 Absen dengan kamera dan lokasi.**
- [ ] **T11.4 Deteksi mock location native.**
- [ ] **T11.5 Antrean offline dengan Drift.**
- [ ] **T11.6 Notifikasi pengingat shift.**
- [ ] **T11.7 Tes widget dan integrasi.**

---

## Fase 12 opsional: Mode kios

Berguna jika perusahaan ingin satu tablet bersama di pintu masuk.

- [ ] **T12.1 Layar kios** dengan QR lokasi berputar, jam, dan status.
- [ ] **T12.2 Absen tanpa login pribadi** memakai kode karyawan dan PIN.
- [ ] **T12.3 Pembatasan perangkat kios** dan mode layar penuh.
- [ ] **T12.4 Catat sumber `kiosk` dan perlakukan sebagai bukti lebih lemah.**
- [ ] **T12.5 Tes penyalahgunaan dan pembatasan laju.**

---

## Fase 13: Payroll terbatas

**Tujuan:** mengubah rekap kehadiran terkunci menjadi payroll yang dapat ditelusuri, disetujui, dan dicetak.

- [ ] **T13.1 Skema payroll**
  - Tabel `employee_salaries`, `payroll_runs`, `payroll_items`, `payroll_item_lines`, dan `payroll_settings`.
  - Semua nominal disimpan sebagai integer rupiah.
  - Indeks unik `payroll_items (payroll_run_id, employee_id)`.

- [ ] **T13.2 Komponen gaji karyawan**
  - Gaji pokok, tunjangan tetap, dan tanggal berlaku.
  - Riwayat perubahan gaji, bukan menimpa nilai lama.
  - Halaman pengaturan gaji per karyawan dengan izin payroll.manage.

- [ ] **T13.3 Generator payroll**
  - Hanya menerima periode absensi yang sudah dikunci.
  - Membuat satu item per karyawan aktif.
  - Menyimpan snapshot kehadiran dan komponen gaji.
  - Menolak generate ulang jika run sudah disetujui.

- [ ] **T13.4 Kalkulator payroll**
  - Implementasi rumus PRD 7.15.3 sebagai service terpisah.
  - Hitung prorata, potongan telat, potongan absen, cuti tidak berbayar, dan lembur per jenis hari.
  - Bulatkan ke 100 rupiah, simpan nilai sebelum pembulatan.
  - Unit test minimal 30 kasus, termasuk masuk tengah bulan dan lembur hari libur.

- [ ] **T13.5 Rincian dan baris manual**
  - Tampilkan setiap baris dengan label, kuantitas, tarif, nilai, dan asal.
  - Tambah pendapatan atau potongan manual dengan alasan wajib.
  - Baris manual ditandai dan masuk audit log.

- [ ] **T13.6 Review, revisi, dan persetujuan**
  - Hitung ulang hanya saat draft.
  - Ajukan persetujuan, lalu setujui oleh pengguna berbeda dengan izin payroll.approve.
  - Setelah disetujui, item terkunci.
  - Batalkan persetujuan dengan alasan dan buat revisi bernomor.

- [ ] **T13.7 Slip gaji**
  - PDF per karyawan dengan komponen, potongan, dan gaji bersih.
  - Mencantumkan periode, nomor revisi, dan waktu cetak.
  - Hanya dapat diunduh karyawan terkait dan peran berizin.

- [ ] **T13.8 Ekspor bank dan rekap**
  - CSV berisi nama, bank, nomor rekening, dan nominal bersih.
  - Rekap total gaji kotor, potongan, dan bersih per departemen.
  - Ekspor tercatat di audit log.

- [ ] **T13.9 Slip di ponsel**
  - Daftar slip per periode.
  - Unduh PDF.
  - Tampilkan batasan bahwa pajak dan BPJS tidak dihitung sistem.

- [ ] **T13.10 Tes dan data demo**
  - Satu run draft dan satu run disetujui.
  - Kasus telat, absen, cuti tidak berbayar, lembur, dan prorata.
  - Uji izin payroll.view, payroll.manage, dan payroll.approve.

**Kriteria fase:** satu periode terkunci dapat diubah menjadi payroll, disetujui, dan menghasilkan slip serta ekspor bank, dengan setiap baris dapat ditelusuri.

---

## Prompt pack

Gunakan prompt berikut secara berurutan. Setiap prompt menyertakan konteks yang sama.

### Pembuka untuk setiap prompt

```text
Kamu bekerja pada proyek Hadir, sistem absensi karyawan.

Baca dua berkas ini sebelum menulis kode:
- docs/PRD-SISTEM-ABSENSI.md
- docs/TASKS-SISTEM-ABSENSI.md

Aturan:
- Kerjakan hanya tugas yang diminta pada prompt ini.
- Jangan menambah fitur di luar tugas.
- Ikuti aturan bisnis di PRD bagian 7 tanpa mengubahnya.
- Tulis atau perbarui tes untuk perilaku baru.
- Jalankan lint, typecheck, dan build sebelum selesai.
- Laporkan file yang berubah, keputusan yang diambil, dan hal yang belum selesai.

Tugas:
```

### Prompt 1: Fondasi

```text
Kerjakan Fase 0 dan Fase 1 pada TASKS-SISTEM-ABSENSI.md.
Hasil akhir: aplikasi bisa login, lima peran memiliki menu dan izin berbeda sesuai PRD 5.3, layout responsif dengan tema terang dan gelap, sesi aman, serta CI hijau.
```

### Prompt 2: Master data

```text
Kerjakan Fase 2. Sertakan peta Leaflet untuk memilih lokasi kerja, CRUD karyawan, dan seeder master data.
```

### Prompt 3: Shift dan jadwal

```text
Kerjakan Fase 3. Papan jadwal mingguan harus bisa dipakai tanpa drag and drop jika itu memperlambat. Prioritas: konflik terdeteksi dan penerbitan tercatat.
```

### Prompt 4: Mesin aturan

```text
Kerjakan Fase 4. Tulis unit test lebih dulu untuk setiap aturan di PRD 7.1 sampai 7.4, lalu implementasi sampai semua lulus. Jangan menulis logika waktu di controller.
```

### Prompt 5: Punch dan PWA

```text
Kerjakan Fase 5. Wajib: QR lokasi berputar pada mode ketat, penolakan jam perangkat yang menyimpang, idempotensi, selfie di penyimpanan privat, dan antrean offline yang jujur menampilkan status.
```

### Prompt 6: Koreksi dan cuti

```text
Kerjakan Fase 6. Koreksi tidak boleh menimpa punch asli. Tambahkan lembur dan tukar shift dengan alur persetujuan. Semua perubahan harus masuk audit log.
```

### Prompt 7: Dashboard dan laporan

```text
Kerjakan Fase 7. Dashboard harus berbeda per peran dan berpusat pada papan hari ini serta antrean pengecualian, bukan empat kartu angka. Setiap angka dapat diklik menuju daftar terfilter. Sertakan keadaan kosong, memuat, galat, dan izin ditolak.
```

### Prompt 8: Keamanan

```text
Kerjakan Fase 8. Wajib: MFA untuk peran istimewa, tes IDOR dan matriks izin, pemisahan tugas payroll, hardening sesi dan cookie, header keamanan dan CSP, batas laju API perangkat, audit dengan rantai hash, cadangan terenkripsi, dan uji pemulihan. Lakukan tinjauan mass assignment, XSS, CSRF, dan kebocoran query. Laporkan temuan sebelum memperbaiki, lalu perbaiki temuan kritis dan tinggi.
```

### Prompt 9: Kualitas

```text
Kerjakan Fase 9. Jalankan audit aksesibilitas dan performa. Perbaiki temuan, jangan hanya mencatatnya.
```

### Prompt 10: Deploy

```text
Kerjakan Fase 10. Sertakan checklist deploy, perintah yang dijalankan, dan hasil smoke test.
```

### Prompt 11: Payroll

```text
Kerjakan Fase 13. Payroll hanya boleh dibuat dari periode absensi yang sudah dikunci. Implementasikan rumus PRD 7.15.3 sebagai service terpisah dengan unit test. Jangan menambahkan perhitungan PPh 21 atau BPJS otomatis. Setiap baris harus menampilkan asal nilainya.
```

---

## Urutan pengerjaan yang tidak boleh dibalik

1. Peran, izin, dan cakupan data sebelum fitur.
2. Aturan absensi sebelum UI absensi.
3. Jadwal sebelum punch.
4. Punch sebelum koreksi.
5. Koreksi sebelum laporan payroll.
6. Idempotensi sebelum antrean offline.
7. Audit log sebelum kunci periode.
8. Kunci periode sebelum payroll.
9. Pemisahan tugas sebelum persetujuan payroll.
10. Payroll sebelum slip gaji dan ekspor bank.
11. Hardening sesi, header, dan berkas sebelum deploy.

Membalik urutan ini biasanya menghasilkan hitung ulang data dan pekerjaan ganda.

## Jebakan yang harus dihindari

- Menyimpan jam sebagai string tanpa zona waktu.
- Menghitung durasi kerja dari punch pertama ke punch terakhir.
- Membuat status absensi bisa diedit manual.
- Menaruh aturan telat di komponen React.
- Membuat koreksi menimpa data asli.
- Menyimpan selfie di folder publik.
- Membuat punch tanpa kunci idempotensi.
- Mengklaim anti-fake GPS pada PWA.
- Menambah fitur payroll penuh sebelum absensi stabil.
- Menunda tes sampai akhir.
- Mengandalkan GPS saja untuk membuktikan lokasi.
- Menjadikan QR sebagai satu-satunya bukti kehadiran.
- Mempercayai jam dari perangkat klien.
- Menyembunyikan tombol tanpa policy di server.
- Memeriksa peran hanya di komponen React.
- Menyimpan token sesi di `localStorage`.
- Membiarkan pengguna menyetujui pengajuannya sendiri.
- Membuat log audit yang dapat diubah atau dihapus.
- Menjalankan produksi dengan `APP_DEBUG=true`.
- Menyimpan rahasia di repo atau build frontend.
- Menyimpan token QR tanpa masa berlaku dan tanpa tanda tangan.
- Membuat payroll dari periode yang belum dikunci.
- Menimpa gaji historis saat komponen gaji berubah.
- Mencampur potongan pajak ke dalam perhitungan otomatis tanpa dasar yang jelas.
