# Audit fitur krusial — 6 Desember 2026

## Kesimpulan
Belum layak dinyatakan seluruh fitur normal. Suite yang ada lulus, tetapi audit tambahan menemukan cacat perhitungan, kontrak form, transisi status, dan otorisasi yang belum dicakup suite. Audit ini tidak mengubah kode bisnis atau data operasional.

## Validasi yang dilakukan
- `php artisan test`: 154 passed, 1101 assertions. Eksekusi eksplisit APP_ENV=testing, DB_CONNECTION=sqlite, DB_DATABASE=:memory:, DB_URL kosong; tidak ada cache config.
- `npm run typecheck`: lulus.
- `npm run lint`: lulus.
- MySQL mendengarkan pada port 3306.
- `php artisan schedule:list`: lima tugas terdaftar. Tidak ditemukan proses scheduler atau Windows Scheduled Task terkait saat inspeksi. Ini bukan bukti bahwa scheduler eksternal tidak pernah dijalankan.
- Dua cacat payroll direproduksi secara terpisah pada SQLite memory. Validator waktu form koreksi juga direproduksi.
- Temuan otorisasi dan konkurensi di bawah berasal dari inspeksi kode, belum seluruhnya diuji melalui HTTP/browser.

## Temuan prioritas tinggi

| Area | Temuan dan dampak | Lokasi | Bukti |
|---|---|---|---|
| Payroll lembur | Menggunakan approved_minutes, bukan lembur aktual dari attendance snapshot. Persetujuan 120 menit dengan aktual nol menghasilkan upah Rp37.500 pada kasus gaji Rp2.200.000. | app/Actions/Payroll/CalculatePayroll.php:95–105 | Direproduksi SQLite |
| Payroll prorata | Karyawan masuk 30 Mei 2026, tanpa hari kerja tersisa, menyebabkan DivisionByZeroError walau tunjangan tetap nol. Satu karyawan dapat menggagalkan seluruh run. | app/Actions/Payroll/CalculatePayroll.php:170 | Direproduksi SQLite |
| Form koreksi | UI mengirim H:i, backend memakai aturan date yang menolak 08:00. combine() juga perlu menggabungkan waktu dengan work_date, bukan hari ini. | resources/js/pages/corrections/index.tsx:277–290; app/Http/Controllers/CorrectionController.php:94–98,274–284 | Validator direproduksi |
| Slip gaji | payroll.view melewati batas perusahaan; akses sendiri mengizinkan draft/pending, bukan hanya approved. Policy yang lebih ketat tidak dipanggil. | app/Http/Controllers/PayrollController.php:299–312 | Inspeksi kode |
| Jadwal bulk | Manager dapat overwrite jadwal published dan mengembalikannya ke draft tanpa schedule.publish. | app/Http/Controllers/ScheduleController.php:190–217 | Inspeksi kode |
| Policy jadwal | Update/delete tidak membatasi perusahaan untuk pembaca global; manager tanpa profil employee jatuh ke return true. | app/Policies/SchedulePolicy.php:26–37 | Inspeksi kode |
| Tukar shift | Pilihan pasangan dan approval belum membatasi kedua sisi secara konsisten; draft bisa dipublikasikan oleh approval manager; pasangan lintas perusahaan dimungkinkan pada kondisi departemen kosong. | app/Http/Controllers/ShiftSwapController.php:98–108,145–160,270–282; app/Policies/ShiftSwapPolicy.php:42–43 | Inspeksi kode |
| Status tukar shift | Swap approved dapat ditolak lewat endpoint, tanpa mengembalikan jadwal yang sudah tertukar. | app/Http/Controllers/ShiftSwapController.php:306–317 | Inspeksi kode |
| Duplikasi swap | Pemeriksaan hanya memeriksa satu orientasi kolom; A↔B dan B↔A/B↔C dapat lolos bersamaan. | app/Http/Controllers/ShiftSwapController.php:180–183 | Inspeksi kode |
| Persetujuan bersamaan | Pemeriksaan status sebelum transaksi tanpa locked reload memungkinkan approve/reject saling menimpa; status dapat berbeda dengan efek absensi. | LeaveController.php:173–189,220–226; OvertimeController.php:146–164,194–200; CorrectionController.php:174–185,239–245; ShiftSwapController.php:244–258,306–317 (semua di app/Http/Controllers) | Analisis interleaving; belum load test |
| Akun berprivilege | HR dapat menurunkan role/menonaktifkan akun istimewa yang memiliki profil employee melalui pengelolaan karyawan. | app/Http/Controllers/EmployeeController.php:278–304; app/Policies/EmployeePolicy.php:26–33 | Inspeksi kode |
| Audit lintas perusahaan | Query audit/export global dan model tanpa atribusi perusahaan. Berisiko jika dipakai multi-perusahaan. | app/Http/Controllers/AuditLogController.php:27–52,88–103 | Inspeksi kode |

## Temuan tambahan dan kebutuhan konfirmasi
- Detail employee mengirim nomor rekening lengkap ke manager; perlu kebijakan field-level (payroll atau diri sendiri). EmployeeController.php:198–207.
- `/dashboard` tidak memeriksa dashboard.view; pencabutan permission menyembunyikan menu tetapi tidak menutup URL.
- Menu absensi pribadi/mobile belum konsisten dengan permission dan keberadaan profil employee; dapat menghasilkan dead-end 403.
- Policy detail sejumlah objek hanya memeriksa scope tanpa permission view; role kustom yang permission-nya dicabut perlu diuji.
- Lookup organisasi dan Company::current() belum sepenuhnya multi-company. Jika aplikasi memang single-company, tetapkan batas dukungan itu secara eksplisit; jangan menganggap isolasi tenant lengkap.
- StoreSelfie mengabaikan hasil put(); CleanupSelfies mengabaikan hasil delete() dan membuang referensi meskipun file gagal dihapus. app/Actions/Attendance/StoreSelfie.php:38–40; app/Console/Commands/CleanupSelfies.php:27–31.
- Notifikasi workflow saat ini sinkron dan database-only; dokumentasi queued delivery/channel di docs/DEPLOYMENT.md perlu diselaraskan.

## Role matrix implementasi default
| Role | Hak yang diharapkan dari seeder | Batas utama |
|---|---|---|
| Super admin | Administrasi perusahaan, payroll approval, unlock periode, role management | Tetap tidak boleh self-approve; scope perusahaan perlu konsisten |
| HR admin | Karyawan, organisasi, jadwal, payroll preparation, report/export | Bukan payroll approver; tidak unlock periode atau kelola permission |
| Manager | Diri sendiri dan bawahan langsung, approval pengajuan tim, draft jadwal, laporan | Tidak publish jadwal, administrasi payroll, atau export laporan |
| Employee | Data sendiri, absensi/pengajuan, perangkat, slip sendiri | Tidak mengakses data rekan atau panel pengelolaan |
| Auditor | Baca data perusahaan dan audit | Tidak mutasi/punch; implementasi mengizinkan audit export tetapi melarang report/payroll export |

RoleMatrixTest dan tes scope sudah menutup banyak jalur normal, tetapi belum membuktikan seluruh endpoint/mutasi aman. Auditor tidak akurat jika dideskripsikan sebagai tidak boleh export apa pun: audit export memang diizinkan tes saat ini.

## Skenario yang sudah lulus suite
- Absensi tepat waktu, toleransi terlambat/pulang awal, istirahat, multi-punch, shift lintas malam, missing out, cuti, hari libur.
- Batas lembur aktual di mesin attendance (belum berarti payroll menggunakan nilai tersebut dengan benar).
- Keamanan tanda tangan punch, idempotency, QR single-use/expiry, geofence, revoked device, consent.
- MFA, recovery code, login/password, session-related authorization tests.
- Lock periode, payroll lifecycle, self-approval, revisi, rendering PDF.
- Scope perusahaan/tim pada endpoint yang tercakup, notifikasi lima role.

## Urutan tindak lanjut
1. Perbaiki payroll aktual/prorata dan form koreksi; tambahkan regresi yang mereproduksi bug.
2. Tutup payslip, schedule policy/bulk, privileged employee target dan field bank.
3. Perbaiki state machine swap, overlap, serta transaksi semua approval dengan locking konsisten.
4. Selaraskan menu dan permission URL; putuskan kebijakan audit export dan tenant.
5. Aktifkan scheduler dengan persetujuan operasional, uji storage failure dan delivery.
6. Uji browser per role memakai akun/data tes, termasuk GPS/kamera/QR di perangkat nyata; uji konkurensi MySQL terpisah.

## Batas audit
Belum dilakukan end-to-end browser seluruh fitur, uji perangkat nyata, pengiriman email eksternal, load test, atau concurrent MySQL integration test. Lulus SQLite tidak menjamin perilaku locking MySQL. Tidak ada klaim semua fitur bebas kendala; temuan belum diperbaiki dalam audit ini.
