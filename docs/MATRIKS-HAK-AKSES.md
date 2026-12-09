# Matriks hak akses per role

Aplikasi ini dipakai oleh **satu perusahaan**. Kewenangan tetap dibedakan per role dan per cakupan data; role tidak otomatis melihat seluruh data hanya karena perusahaan sama.

Sumber kebenaran teknis: `database/seeders/RolesAndPermissionsSeeder.php` (permission) dan policy/controller (penegakan). Menu hanya mengikuti permission; server tetap menolak akses langsung yang tidak berhak.

## Ringkasan menu dan kemampuan

| Area | Super admin | HR admin | Manajer | Karyawan | Auditor |
|---|---|---|---|---|---|
| Ringkasan | Kesehatan sistem & seluruh perusahaan | Kesiapan operasional HR | Kehadiran tim langsung | Kehadiran pribadi | Ringkasan kehadiran (baca) |
| Absensi saya / mode ponsel | — (tanpa pengajuan pribadi) | — (tanpa pengajuan pribadi) | Milik sendiri | Milik sendiri | — |
| Rekap absensi & papan kehadiran | Semua | Semua | Tim langsung | — | Semua (baca) |
| Jadwal kerja | Kelola & terbitkan | Kelola & terbitkan | Susun draf tim | Lihat milik sendiri | Lihat (baca) |
| Laporan | Lihat & ekspor | Lihat & ekspor | Lihat (tanpa ekspor) | — | Lihat; ekspor laporan ditolak |
| Data karyawan | Semua + role khusus | Semua, kecuali akun istimewa | Tim langsung | Milik sendiri | Semua (baca) |
| Struktur, lokasi, shift | Kelola | Kelola | Lihat | Lihat shift | Lihat |
| Koreksi, cuti, lembur, tukar shift | Lihat & setujui | Lihat & setujui | Ajukan & setujui tim | Ajukan & lihat sendiri | Lihat (baca) |
| Persetujuan tukar shift | Ya + wewenang terbitkan jadwal | Ya + wewenang terbitkan jadwal | Ya, bila punya wewenang terbitkan jadwal | — | — |
| Payroll | Kelola, setujui, ekspor | Kelola & ajukan, tidak menyetujui, tidak ekspor | Slip sendiri | Slip sendiri yang sudah dirilis | Lihat (baca) |
| Buka periode terkunci | Ya | Tidak | Tidak | Tidak | Tidak |
| Jejak audit | Lihat & ekspor | Tidak (kontrol super admin/auditor) | Tidak | Tidak | Lihat & ekspor |
| Pengaturan sistem & role | Ya | Tidak | Tidak | Tidak | Tidak |
| Hak akses (matriks baca) | Ya | Tidak | Tidak | Tidak | Tidak |
| Perangkat & selfie | Semua perangkat | Semua perangkat | Perangkat sendiri | Perangkat sendiri | Tidak |
| Notifikasi | Ya | Ya | Ya | Ya | Ya |

## Batas penting
- **Akun istimewa** (super admin, HR admin, atau pemegang wewenang payroll/audit/role/pengaturan) tidak dapat diubah, diturunkan role-nya, atau dinonaktifkan melalui menu Data karyawan.
- **Nomor rekening** hanya terlihat oleh pemilik dan staf payroll berwenang.
- **Slip gaji mandiri** hanya tersedia setelah payroll disetujui; HR tetap dapat meninjau draf sebagai bagian persiapan.
- **Persetujuan sendiri** ditolak untuk koreksi, cuti, lembur, tukar shift, dan payroll.
- **Perubahan jadwal yang sudah terbit** membutuhkan wewenang terbitkan jadwal.
- Karyawan tanpa profil karyawan terhubung tidak diberi menu mode ponsel atau absensi pribadi.
- **Data karyawan** hanya muncul untuk role dengan `employee.view.any` atau `employee.view.team`. Karyawan hanya melihat data dirinya di Ringkasan/Profil, sehingga menu direktori tidak ditampilkan.
- **Rekap absensi & papan kehadiran** hanya untuk `attendance.view.any`/`team`; karyawan memakai **Absensi saya**.
- **Menu sidebar hanya menampilkan yang benar-benar bisa dibuka.** Satu fungsi `canOpenNavItem()` dipakai sidebar dan halaman Hak akses, dan setiap menu dipetakan ke permission yang sama dengan penegakan server. Bila role tidak berhak, menunya tidak muncul.
- Setiap role memakai matriks permission **eksplisit**; tidak ada lagi pola "semua permission kecuali beberapa" yang bisa diam-diam memberi akses tambahan ke HR.
- **Satu sumber aturan.** Permission yang dikirim ke browser diambil dari `RoleGuard::effectivePermissions()`, bukan langsung dari tabel permission. Menu tidak mungkin menampilkan kemampuan yang ditolak server.
- **Izin swalayan hanya untuk yang punya profil karyawan.** Super admin dan HR tidak diberi `attendance.view.self`, `employee.view.self`, atau `payslip.view.self` karena akun mereka tidak terhubung ke data karyawan.
- **Perangkat punya izin sendiri.** `device.view` = perangkat sendiri; `device.view.any` = register seluruh perusahaan (HR, super admin). Manajer hanya melihat perangkatnya sendiri.
- **Label menu mengikuti cakupan.** Manajer melihat "Data tim", "Absensi tim", dan "Papan tim"; HR melihat "Data karyawan", "Rekap absensi", dan "Papan kehadiran".

## Perubahan akses
Ubah permission role di `RolesAndPermissionsSeeder::matrix()` (atau menu Pengaturan sistem oleh super admin). Setelah mengubah seed, jalankan seeder role dan bersihkan cache permission. Jangan mengandalkan penyembunyian menu sebagai pengamanan.

## Tukar shift: aturan status
- **Belum disetujui** → dapat diterima rekan, ditolak, atau dibatalkan pemohon.
- **Sudah disetujui** → jadwal kedua karyawan sudah tertukar. Untuk membatalkan gunakan **aksi `revoke`** (butuh `shift_swap.approve` + `schedule.publish`): jadwal dikembalikan ke semula, absensi kedua karyawan dihitung ulang, dan status menjadi `cancelled` dengan catatan pembatalan. Penolakan biasa tidak dapat dipakai.
- **Satu jadwal hanya boleh ada di satu pengajuan aktif** (termasuk pasangan terbalik). Swap yang sudah disetujui tetap mengunci kedua jadwal sampai dibalik.
- **Persetujuan tidak pernah menerbitkan draf.** Bila salah satu jadwal bukan lagi `published`, persetujuan ditolak dan tidak ada yang berubah.

## Sinkronisasi menu dan server
Matriks permission dan sidebar harus selalu sepakat. Bila permission sebuah role berubah, ubah `resources/js/components/hadir/navigation.ts` pada `permission` menu terkait, lalu jalankan `php artisan test --filter=RoleNavigationTest`. Tes tersebut memastikan setiap menu yang disembunyikan untuk sebuah role memang ditolak server (403), sehingga menu tidak pernah menunjuk ke halaman yang tidak boleh dibuka.
