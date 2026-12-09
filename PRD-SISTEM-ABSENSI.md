# PRD: Hadir, Sistem Absensi Karyawan

| Field | Isi |
|---|---|
| Nama produk | Hadir (nama kerja, bebas diganti) |
| Versi dokumen | 1.0 |
| Tanggal | 5 Desember 2026 |
| Status | Draft siap implementasi |
| Pemilik produk | Gungde |
| Target MVP | 6 minggu |
| Basis teknologi | Laravel 12, Inertia, React 19, TypeScript, Tailwind CSS 4, MySQL |

## 0. Cara membaca dokumen ini

Dokumen ini terdiri dari dua berkas:

- `PRD-SISTEM-ABSENSI.md` berisi keputusan produk, aturan bisnis, arsitektur, dan kriteria penerimaan.
- `TASKS-SISTEM-ABSENSI.md` berisi backlog teknis berurutan yang siap dieksekusi agen AI.

Bagian 7 bersifat normatif. Jika kode berbeda dari aturan di bagian 7, kode dianggap salah dan harus diperbaiki, bukan dokumennya.

## 1. Ringkasan produk

Hadir adalah sistem absensi karyawan untuk perusahaan dengan banyak karyawan, beberapa lokasi kerja, dan shift bergilir. Sistem mencatat kehadiran melalui web dan aplikasi terpasang di ponsel, memvalidasi lokasi dan perangkat, menghitung keterlambatan serta lembur, lalu menyediakan rekap yang siap dipakai bagian payroll.

Produk ini bukan sekadar tombol masuk dan pulang. Nilainya ada pada tiga hal:

1. **Aturan yang tegas.** Setiap punch diuji terhadap jadwal, lokasi, perangkat, dan waktu.
2. **Bukti yang dapat diaudit.** Setiap perubahan menyimpan siapa, kapan, dan nilai sebelum serta sesudahnya.
3. **Antrean pengecualian.** HR tidak membaca seluruh data, tetapi hanya baris yang butuh keputusan.

### 1.1 Pembeda utama

Hal berikut yang membedakan Hadir dari aplikasi absensi biasa dan dari proyek sebelumnya di portofolio:

1. **Bukti lokasi berlapis.** GPS, QR berputar di lokasi, kecocokan WiFi, pengikatan perangkat, dan deteksi mock location pada aplikasi native. Satu lapisan bisa gagal, lapisan lain menahan.
2. **Trust level per punch.** Setiap punch mendapat status `verified`, `review`, atau `blocked`, bukan hanya diterima atau ditolak.
3. **Tanggal kerja eksplisit.** Shift lintas tengah malam dihitung benar, termasuk pasangan masuk dan keluar lebih dari satu kali.
4. **Idempotensi dan unggah offline.** Koneksi putus tidak menghasilkan punch ganda.
5. **Koreksi tanpa menimpa data.** Nilai asli tetap tersimpan, perubahan dicatat sebagai adjustment.
6. **Kunci periode dan rekap payroll.** Angka yang sudah dikunci tidak bisa berubah diam-diam.
7. **Audit yang tidak bisa dihapus.** Setiap perubahan punya aktor, waktu, dan nilai sebelum serta sesudah.
8. **Antrean pengecualian, bukan lautan data.** HR bekerja dari kejanggalan, bukan dari seluruh baris.
9. **Kontrol akses berlapis.** Izin per aksi, cakupan data per peran, pemisahan tugas, dan audit yang tidak dapat diubah.
10. **Batas keamanan ditulis terbuka.** Tidak ada klaim sertifikasi atau jaminan yang belum diuji.

### 1.2 Perbandingan dengan absensi biasa

| Aspek | Absensi biasa | Hadir |
|---|---|---|
| Validasi lokasi | Radius GPS saja | GPS, QR berputar, WiFi, perangkat |
| Bukti | Foto tanpa metadata | Foto, hash, koordinat, akurasi, perangkat, tanda tangan payload |
| Shift malam | Sering salah tanggal | `work_date` eksplisit dan diuji |
| Koneksi putus | Punch hilang atau ganda | Antrean lokal dengan idempotensi |
| Koreksi | Timpa data lewat chat | Pengajuan, persetujuan, adjustment, audit |
| Rekap | Spreadsheet manual | Laporan dan ekspor payroll |
| Kejanggalan | Ditemukan belakangan | Antrean pengecualian harian |
| Klaim keamanan | Berlebihan | Ditulis sesuai implementasi |

## 2. Latar belakang dan masalah

Perusahaan dengan ratusan karyawan biasanya menghadapi masalah berikut:

- Absensi dicatat di spreadsheet, sehingga rawan salah dan sulit diaudit.
- Karyawan saling menitipkan absen.
- Lokasi absen tidak diverifikasi.
- Shift bergilir dan shift malam membuat perhitungan tanggal kacau.
- Koreksi absensi dilakukan lewat chat, tanpa jejak.
- Rekap payroll disusun ulang setiap bulan.

Hadir menyelesaikan masalah tersebut dengan satu sumber data, aturan yang dijalankan server, dan jejak audit.

## 3. Tujuan dan metrik keberhasilan

### Tujuan produk

1. Karyawan dapat menyelesaikan absen masuk dalam waktu kurang dari 20 detik.
2. HR dapat melihat seluruh pengecualian hari ini dalam satu layar.
3. Setiap koreksi absensi memiliki pengaju, penyetuju, dan alasan.
4. Rekap payroll dapat diunduh dalam satu tindakan.
5. Aturan absensi dihitung di server dan dapat diuji otomatis.
6. Payroll bulanan dapat dibuat dari rekap kehadiran terkunci, dengan setiap potongan dan lembur dapat ditelusuri asalnya.
7. Setiap akses data mengikuti peran dan cakupan yang ditetapkan.
8. Tidak ada perubahan sensitif yang terjadi tanpa jejak audit.

### Metrik target

Angka berikut adalah target yang harus diukur setelah rilis, bukan klaim.

| Metrik | Target |
|---|---|
| Punch berhasil pada percobaan pertama | di atas 95 persen |
| Waktu unggah punch (p95) | di bawah 2 detik |
| Koreksi absensi per bulan | di bawah 3 persen dari total hari kerja |
| Waktu muat dashboard (p75) | di bawah 2,5 detik |
| Selisih rekap payroll dengan data absensi | nol |
| Waktu membuat payroll satu periode | di bawah 60 detik untuk 2.000 karyawan |
| Payroll yang dihitung ulang setelah disetujui | nol |
| Pelanggaran akses lintas peran pada uji IDOR | nol |
| Aksi sensitif tanpa entri audit | nol |
| Temuan kritis atau tinggi yang terbuka saat rilis | nol |
| Waktu pemulihan dari cadangan | di bawah 4 jam |

## 4. Di luar cakupan MVP

Hal berikut sengaja tidak dikerjakan pada versi pertama:

- Perhitungan PPh 21, BPJS, dan potongan sesuai peraturan perpajakan.
- Transfer bank otomatis dan integrasi payment gateway.
- Payroll multi-negara atau multi-mata uang.
- Klaim bahwa slip gaji patuh regulasi tanpa kajian hukum.
- Pengenalan wajah dan liveness detection.
- Integrasi mesin fingerprint atau face terminal.
- SSO, SAML/OIDC, dan sinkronisasi direktori SCIM.
- Peran kustom per perusahaan dan izin tingkat field.
- WAF, SIEM, dan DLP.
- Model SaaS multi-perusahaan dengan langganan.
- Aplikasi iOS.
- Integrasi WhatsApp API.
- Payroll lembur otomatis tanpa persetujuan.

## 5. Peran dan hak akses

### 5.1 Prinsip

- **Deny by default.** Pengguna hanya mendapat izin yang diberikan eksplisit.
- **Least privilege.** Izin payroll, gaji, dan audit tidak diberikan hanya karena seseorang adalah HR.
- **Pemisahan tugas.** Pembuat tidak boleh menjadi penyetuju untuk hal yang sama.
- **Cakupan data mengikuti organisasi.** Karyawan melihat dirinya, Manager melihat timnya, HR melihat perusahaan.
- **Pemeriksaan di server.** Menyembunyikan menu bukan kontrol keamanan.
- **Aksi sensitif memerlukan alasan dan jejak audit.**
- **Akses ditinjau berkala** dan saat karyawan pindah peran atau berhenti.

### 5.2 Peran

| Peran | Tanggung jawab utama | Cakupan data |
|---|---|---|
| Super Admin | Konfigurasi sistem, peran, integrasi, audit, persetujuan payroll | Seluruh perusahaan |
| HR Admin | Data karyawan, jadwal, absensi, koreksi, cuti, laporan, penyiapan payroll | Seluruh perusahaan |
| Manager | Melihat tim sendiri, menyetujui koreksi, cuti, lembur, dan tukar shift tim | Hanya bawahan langsung |
| Karyawan | Absen, melihat riwayat, mengajukan koreksi, cuti, lembur, tukar shift | Hanya dirinya |
| Auditor | Membaca data, laporan, dan log audit tanpa mengubah apa pun | Seluruh perusahaan, baca saja |

Catatan penting:

- Manager tidak otomatis melihat gaji atau slip karyawan.
- Super Admin tidak dapat melakukan punch atas nama karyawan. Punch selalu berasal dari akun karyawan itu sendiri.
- Auditor tidak dapat mengunduh selfie, mengekspor payroll, atau mengubah status.
- Peran tidak diberikan lewat antarmuka klien. Peran disimpan di server dan diperiksa setiap permintaan.

### 5.3 Daftar izin

Izin memakai pola `resource.action`. Daftar ini yang di-seed dan diuji, bukan sekadar nama peran.

| Izin | Super Admin | HR Admin | Manager | Karyawan | Auditor |
|---|---|---|---|---|---|
| `dashboard.view` | ya | ya | ya | ya | ya |
| `employee.view.any` | ya | ya | tidak | tidak | ya |
| `employee.view.team` | ya | ya | ya | tidak | ya |
| `employee.view.self` | ya | ya | ya | ya | tidak |
| `employee.manage` | ya | ya | tidak | tidak | tidak |
| `org.view` | ya | ya | baca | tidak | ya |
| `org.manage` | ya | ya | tidak | tidak | tidak |
| `shift.view` | ya | ya | ya | baca | ya |
| `shift.manage` | ya | ya | tidak | tidak | tidak |
| `schedule.view` | ya | ya | tim | sendiri | ya |
| `schedule.manage` | ya | ya | tim | tidak | tidak |
| `schedule.publish` | ya | ya | tidak | tidak | tidak |
| `attendance.view.any` | ya | ya | tidak | tidak | ya |
| `attendance.view.team` | ya | ya | ya | tidak | ya |
| `attendance.view.self` | ya | ya | ya | ya | tidak |
| `attendance.review` | ya | ya | tim | tidak | tidak |
| `correction.request` | tidak | tidak | ya | ya | tidak |
| `correction.view` | ya | ya | tim | diri | ya |
| `correction.approve` | ya | ya | tim | tidak | tidak |
| `leave.request` | tidak | tidak | ya | ya | tidak |
| `leave.view` | ya | ya | tim | diri | ya |
| `leave.approve` | ya | ya | tim | tidak | tidak |
| `overtime.request` | tidak | tidak | ya | ya | tidak |
| `overtime.view` | ya | ya | tim | diri | ya |
| `overtime.approve` | ya | ya | tim | tidak | tidak |
| `shift_swap.request` | tidak | tidak | ya | ya | tidak |
| `shift_swap.view` | ya | ya | tim | diri | ya |
| `shift_swap.approve` | ya | ya | tim | tidak | tidak |
| `device.view` | ya | ya | tim | diri | tidak |
| `device.revoke` | ya | ya | tidak | tidak | tidak |
| `selfie.view` | ya | ya | tim | diri | tidak |
| `report.view` | ya | ya | tim | tidak | ya |
| `report.export` | ya | ya | tidak | tidak | tidak |
| `report.payroll` | ya | ya | tidak | tidak | ya |
| `payroll.view` | ya | ya | tidak | tidak | ya |
| `payslip.view.self` | ya | ya | ya | ya | tidak |
| `payroll.manage` | ya | ya | tidak | tidak | tidak |
| `payroll.approve` | ya | tidak otomatis | tidak | tidak | tidak |
| `payroll.export` | ya | ya | tidak | tidak | tidak |
| `period.lock` | ya | ya | tidak | tidak | tidak |
| `period.unlock` | ya | tidak | tidak | tidak | tidak |
| `settings.manage` | ya | ya | tidak | tidak | tidak |
| `role.manage` | ya | tidak | tidak | tidak | tidak |
| `audit.view` | ya | ya | tidak | tidak | ya |

`org.manage` mencakup departemen, jabatan, dan lokasi kerja.

HR Admin dapat diberi `payroll.approve` secara eksplisit, tetapi tetap tidak boleh menyetujui run yang ia buat sendiri. Jika perusahaan hanya punya satu orang dengan izin tersebut, Super Admin yang menyetujui.

### 5.4 Cakupan data

| Cakupan | Aturan | Ditegakkan di |
|---|---|---|
| Diri sendiri | Hanya baris dengan `employee_id` milik pengguna | Query scope dan policy |
| Tim | Hanya karyawan dengan `manager_id` menunjuk ke pengguna | Query scope dan policy |
| Perusahaan | Seluruh karyawan dalam satu perusahaan | Policy dan filter perusahaan |
| Baca saja | Tidak ada tombol atau endpoint tulis | Middleware dan policy |
| Payroll | Hanya izin payroll, tidak terlihat oleh Manager | Policy terpisah |

Aturan tambahan:

- Relasi atasan memakai `manager_id` langsung. Jika atasan berubah, cakupan ikut berubah pada permintaan berikutnya.
- Karyawan nonaktif tidak muncul di papan harian, tetapi datanya tetap tersedia untuk laporan dan audit.
- Perusahaan tunggal pada MVP. Kolom `company_id` tetap disiapkan agar isolasi data tidak perlu dibongkar saat multi-perusahaan ditambahkan.

### 5.5 Pemisahan tugas

| Aksi | Aturan |
|---|---|
| Menyetujui payroll | Penyetuju tidak boleh pembuat run. Wajib izin `payroll.approve` dan konfirmasi ulang |
| Menyetujui koreksi | Pemohon tidak boleh menyetujui pengajuannya sendiri |
| Membuka kunci periode | Hanya Super Admin, alasan wajib, konfirmasi ulang, audit log |
| Mengubah gaji | Izin `payroll.manage`, alasan wajib, riwayat nilai lama disimpan, konfirmasi ulang |
| Mengubah peran | Hanya Super Admin, tidak boleh menghapus Super Admin terakhir |
| Mencabut perangkat | HR Admin, alasan opsional, audit log |
| Mengekspor payroll | Izin `payroll.export`, konfirmasi ulang, audit log, berkas diberi penanda pengguna dan waktu |
| Melihat selfie | Izin `selfie.view` dan hanya dalam cakupan data |

### 5.6 Lapisan penegakan

| Lapisan | Fungsi |
|---|---|
| Middleware route | `auth`, `verified`, dan `permission:...` menolak lebih awal |
| FormRequest | `authorize()` memeriksa izin dan cakupan sebelum validasi |
| Policy | Aturan per model, misalnya hanya pemilik atau atasan |
| Query scope | Membatasi baris yang boleh dibaca, bukan hanya menyembunyikan tombol |
| Resource | Menghapus field sensitif dari respons, misalnya gaji pada endpoint Manager |
| Antarmuka | Menyembunyikan aksi yang tidak diizinkan, sebagai kenyamanan saja |
| Tes otomatis | Matriks izin dan IDOR diuji untuk setiap peran |

Perbedaan respons:

- Tidak punya izin sama sekali: `403`.
- Objek di luar cakupan: `404`, agar keberadaan data tidak bocor.
- Sesi habis: `401` dan arahkan masuk kembali.

### 5.7 Siklus hidup akses

- Hanya Super Admin yang dapat memberikan atau mencabut peran.
- Super Admin terakhir tidak dapat dicabut atau dinonaktifkan.
- Menonaktifkan karyawan mengakhiri sesi aktif dan mencabut token perangkat.
- Perubahan peran langsung berlaku, menghapus cache izin, dan mengakhiri sesi lain milik pengguna tersebut.
- Tinjauan akses dilakukan setiap kuartal dan setelah mutasi karyawan.
- Hasil tinjauan dapat diekspor untuk auditor.
- Semua perubahan peran dan izin masuk audit log.

### 5.8 Ringkasan untuk pembaca cepat

Matriks berikut dipertahankan sebagai ringkasan untuk pembaca cepat. Jika berbeda dengan bagian 5.3, bagian 5.3 yang berlaku.

| Area | Super Admin | HR Admin | Manager | Karyawan | Auditor |
|---|---|---|---|---|---|
| Dashboard perusahaan | ya | ya | tim | tidak | ya |
| Data karyawan | ya | ya | tim | diri | baca |
| Shift dan jadwal | ya | ya | tim | baca | baca |
| Lokasi kerja | ya | ya | tidak | tidak | baca |
| Punch absensi | tidak | tidak | tidak | ya | tidak |
| Koreksi absensi | ya | ya | setujui tim | ajukan | baca |
| Cuti | ya | ya | setujui tim | ajukan | baca |
| Laporan dan ekspor | ya | ya | tim | tidak | baca |
| Payroll | ya | ya | tidak | tidak | baca |
| Persetujuan payroll | ya | tidak otomatis | tidak | tidak | tidak |
| Pengaturan aturan | ya | ya | tidak | tidak | tidak |
| Log audit | ya | ya | tidak | tidak | ya |

Izin ditegakkan dengan Laravel Policy dan Spatie Permission. Menu yang disembunyikan bukan pengganti pemeriksaan server.

## 6. Alur utama

### 6.1 Pagi hari, karyawan

```text
Buka aplikasi
  -> melihat shift hari ini dan hitung mundur
  -> tekan Absen Masuk
  -> kamera depan mengambil selfie
  -> lokasi diambil, akurasi dan jarak ke lokasi kerja ditampilkan
  -> kirim
  -> server memvalidasi jadwal, lokasi, perangkat, dan duplikasi
  -> berhasil: waktu, lokasi, dan status keterlambatan ditampilkan
  -> gagal: alasan spesifik dan langkah berikutnya ditampilkan
```

### 6.2 Hari kerja, HR

```text
Buka dashboard
  -> melihat ringkasan hadir, telat, belum absen, cuti
  -> membuka antrean pengecualian
  -> memeriksa punch bertanda risiko
  -> menyetujui atau menolak koreksi
  -> menghubungi karyawan yang belum absen
```

### 6.3 Akhir bulan

```text
Buka laporan
  -> pilih periode dan departemen
  -> periksa ringkasan
  -> kunci periode
  -> ekspor rekap payroll CSV atau XLSX
```

### 6.4 Alur koreksi

```text
Karyawan mengajukan koreksi + alasan + bukti
  -> status pending
  -> Manager atau HR memeriksa selisih nilai lama dan baru
  -> setuju: adjustment dicatat, hari dihitung ulang, audit log dibuat
  -> tolak: alasan penolakan wajib diisi
```

## 7. Aturan absensi

Bagian ini adalah inti produk. Semua aturan harus diimplementasikan sebagai layanan domain yang dapat diuji tanpa HTTP.

### 7.1 Tanggal kerja dan shift

Setiap shift memiliki `start_time`, `end_time`, `break_minutes`, dan penanda `crosses_midnight`.

- `work_date` adalah tanggal mulainya shift, bukan tanggal punch.
- Shift 23:00 sampai 07:00 tanggal 2 Desember memiliki `work_date` 2 Desember.
- Satu karyawan hanya boleh memiliki satu jadwal per `work_date`.
- Shift disimpan dalam zona waktu perusahaan, default `Asia/Makassar`.
- Waktu di database disimpan dalam UTC, ditampilkan dalam zona waktu perusahaan.

### 7.2 Pemetaan punch ke jadwal

Punch dianggap milik sebuah jadwal jika berada dalam jendela:

```text
mulai_jendela = shift_start - 120 menit
akhir_jendela = shift_end + 240 menit
```

Jika satu punch masuk ke dua jadwal, pilih jadwal dengan selisih waktu mulai terkecil. Jika tidak ada jadwal, punch dicatat sebagai `off_schedule` dan masuk antrean pengecualian.

### 7.3 Perhitungan

```text
telat_menit       = maks(0, punch_in - (shift_start + toleransi_telat))
pulang_cepat_menit = maks(0, (shift_end - toleransi_pulang) - punch_out)
lembur_menit      = maks(0, punch_out - (shift_end + toleransi_lembur))
```

Ketentuan tambahan:

- Toleransi telat bawaan 10 menit.
- Toleransi pulang cepat bawaan 5 menit.
- Lembur hanya dihitung jika disetujui, minimal 30 menit.
- Punch yang lebih awal dari jendela ditolak, bukan dihitung sebagai lembur.
- Jika karyawan memiliki beberapa pasang masuk dan keluar, durasi kerja adalah jumlah seluruh pasangan, bukan selisih punch pertama dan terakhir.
- Jika hanya ada satu pasangan dan durasi melewati 6 jam, `break_minutes` dikurangkan satu kali.
- Semua nilai disimpan dalam satuan menit dan detik, bukan jam desimal.

### 7.4 Status harian

Status dihitung server, tidak boleh diisi manual.

| Status | Kondisi |
|---|---|
| `holiday` | Tanggal termasuk hari libur perusahaan atau nasional |
| `day_off` | Tidak ada jadwal dan bukan hari kerja |
| `on_leave` | Cuti disetujui mencakup tanggal tersebut |
| `absent` | Ada jadwal, tidak ada punch masuk, dan waktu melewati batas tidak hadir |
| `late` | Ada punch masuk setelah toleransi telat |
| `present` | Ada punch masuk dalam toleransi |

Batas tidak hadir bawaan adalah 120 menit setelah jam mulai shift. Status `present` dan `late` dapat memiliki penanda tambahan:

- `missing_out` jika belum ada punch keluar.
- `outside_geofence`.
- `low_accuracy`.
- `unregistered_device`.
- `corrected` jika ada koreksi yang disetujui.

Penanda tidak mengubah status, tetapi memindahkan baris ke antrean pengecualian.

### 7.5 Validasi lokasi dan bukti kehadiran

Absen di luar radius tidak dapat dicegah hanya dengan GPS. GPS bisa dipalsukan, dan akurasi di dalam gedung bisa melenceng puluhan meter. Karena itu sistem memakai bukti berlapis, bukan satu pemeriksaan.

#### 7.5.1 Lapisan bukti

| Lapisan | Bukti | Kekuatan | Tahap |
|---|---|---|---|
| L1 | Koordinat GPS di dalam radius | Dasar, mudah dipalsukan | MVP |
| L2 | Akurasi GPS dan jarak | Menyaring data buruk | MVP |
| L3 | Perangkat terdaftar | Mempersulit pemakaian akun orang lain | MVP |
| L4 | QR lokasi berputar yang dipindai di lokasi | Bukti berada di titik fisik | MVP |
| L5 | Cocokkan SSID atau BSSID WiFi kantor | Bukti berada di jaringan lokasi | Fase 2 |
| L6 | Beacon BLE di pintu masuk | Bukti jarak fisik pendek | Fase 3 |
| L7 | Deteksi mock location native | Menandai lokasi palsu di Android | Fase Flutter |
| L8 | Skor anomali dan tinjauan HR | Menangkap pola yang lolos | MVP |

#### 7.5.2 QR lokasi berputar

Ini pembeda utama dari absensi biasa.

- Setiap lokasi memiliki layar QR, bisa berupa tablet di pintu masuk atau halaman yang dibuka petugas.
- QR berisi token acak yang berlaku 30 detik dan diperbarui otomatis.
- Token ditandatangani server dengan HMAC sehingga tidak bisa dibuat sendiri.
- Karyawan memindai QR dari dalam aplikasi sebelum atau sesudah mengambil selfie.
- Server memeriksa tanda tangan, masa berlaku, dan lokasi QR.
- Token yang sudah dipakai dicatat agar tidak dapat dipakai ulang.
- Mode ketat mewajibkan QR. Mode longgar hanya menandai punch tanpa QR.
- Kebijakan per lokasi: `gps_only`, `gps_and_qr`, atau `gps_qr_and_wifi`.

Batasan yang harus ditulis jujur: QR bisa difoto dan dikirim ke orang lain dalam 30 detik. Karena itu QR bukan bukti tunggal. QR digabung dengan selfie, perangkat terdaftar, dan tinjauan anomali.

#### 7.5.3 Pemeriksaan teknis

- Jarak memakai haversine.
- Radius bawaan 150 meter.
- Akurasi di atas 100 meter ditandai `low_accuracy`.
- Selisih jam perangkat dan server di atas 5 menit ditandai `clock_skew` dan ditolak.
- Waktu server selalu menjadi acuan, bukan waktu perangkat.
- Payload punch ditandatangani dengan token perangkat agar isi tidak dapat diubah di perjalanan.
- Punch di luar radius ditolak, tetapi percobaannya tetap disimpan untuk audit.
- Lokasi tanpa koordinat tidak dapat dipakai.

#### 7.5.4 Pengaturan radius

- Radius disimpan per lokasi kerja, bukan satu angka global. `work_locations.radius_m` adalah acuan saat memeriksa punch.
- `settings` menyimpan nilai bawaan 150 meter untuk lokasi baru.
- Nilai diizinkan 25 sampai 1.000 meter. Di bawah 50 meter ditandai sebagai risiko karena akurasi GPS dalam gedung sering 20 sampai 50 meter.
- HR mengatur radius dari halaman lokasi: klik titik di peta, geser slider, atau ketik angka. Pratinjau lingkaran langsung terlihat.
- Setiap lokasi dapat berbeda. Kantor pusat bisa 100 meter, gudang 300 meter, dan cabang 75 meter.
- Perubahan radius tercatat di audit log dan berlaku untuk punch berikutnya. Punch lama tidak dihitung ulang.
- Aplikasi ponsel menampilkan jarak ke titik lokasi dan akurasi GPS sebelum tombol kirim ditekan.
- Radius hanyalah salah satu syarat. Mode `gps_and_qr` atau `gps_qr_and_wifi` tetap berlaku meskipun jarak berada di dalam radius.
- Lokasi tanpa koordinat atau dengan radius nol tidak dapat dipakai untuk absensi.

Contoh pengaturan yang wajar:

| Jenis lokasi | Radius | Alasan |
|---|---:|---|
| Kantor pusat di gedung bertingkat | 100 m | Akurasi dalam gedung lebih buruk |
| Cabang kecil | 75 m | Area terbatas, titik masuk jelas |
| Gudang atau pabrik | 300 m | Area kerja luas dan berpagar |
| Proyek atau lokasi sementara | 500 m | Batas area proyek, ditinjau berkala |

#### 7.5.5 Keputusan punch

| Kondisi | Keputusan |
|---|---|
| Dalam radius, akurasi baik, QR valid, perangkat terdaftar | diterima, `verified` |
| Dalam radius, tanpa QR pada mode wajib QR | ditolak, `qr_required` |
| Di luar radius | ditolak, `outside_geofence` |
| Akurasi buruk tetapi dalam radius | diterima, `review` |
| Perangkat tidak terdaftar | ditolak, `device_not_registered` |
| Jam perangkat menyimpang | ditolak, `clock_skew` |
| QR kedaluwarsa | ditolak, `qr_expired` |
| Tanda tangan payload tidak valid | ditolak, `signature_invalid` |

### 7.6 Pengikatan perangkat

- Saat login pertama di perangkat baru, server membuat catatan perangkat dan token acak.
- Token ditampilkan sekali, disimpan di penyimpanan aman perangkat, dan di server hanya disimpan hash.
- Maksimal 2 perangkat aktif per karyawan.
- Perangkat baru melebihi batas harus dicabut oleh HR atau diverifikasi lewat kode OTP ke Manager pada fase 2.
- Punch dari perangkat tidak dikenal ditandai `unregistered_device` dan masuk antrean pengecualian.
- HR dapat mencabut perangkat kapan saja. Pencabutan tercatat di audit log.
- Token perangkat dipakai untuk menandatangani payload punch.
- Mencabut perangkat juga mengakhiri sesi aktif perangkat tersebut.
- Penghapusan perangkat sendiri dibatasi sekali per 7 hari untuk mencegah pertukaran perangkat berulang.
- Setiap perangkat memiliki batas laju punch sendiri, bukan hanya per akun.

### 7.7 Deteksi risiko

Setiap punch menyimpan `risk_flags` berupa array dan `trust_level`.

| Penanda | Tingkat | Sumber |
|---|---|---|
| `outside_geofence` | tinggi | Server |
| `unregistered_device` | tinggi | Server |
| `mock_location` | tinggi | Hanya aplikasi native fase 2 |
| `signature_invalid` | tinggi | Server |
| `clock_skew` | tinggi | Server |
| `qr_required` | tinggi | Server |
| `qr_expired` | tinggi | Server |
| `low_accuracy` | sedang | Server |
| `impossible_travel` | sedang | Server |
| `duplicate_selfie` | sedang | Server |
| `wifi_mismatch` | sedang | Fase 2 |
| `reused_qr` | sedang | Server |
| `off_schedule` | rendah | Server |
| `vpn_or_proxy` | rendah | Fase 2 |

Aturan trust level:

- `verified`: tidak ada penanda tingkat tinggi.
- `review`: ada penanda sedang atau rendah.
- `blocked`: ada penanda tinggi.

Ambang dan daftar penanda disimpan di tabel pengaturan agar dapat diubah tanpa mengubah kode.

### 7.8 Idempotensi

- Klien membuat `idempotency_key` berupa UUID untuk setiap percobaan punch.
- Server menyimpan kunci dalam indeks unik.
- Permintaan ulang dengan kunci yang sama mengembalikan hasil sebelumnya, bukan membuat punch baru.
- Kunci yang sama dengan isi berbeda menghasilkan HTTP 409.
- Percobaan yang gagal validasi tetap menyimpan kunci agar tidak terjadi pengiriman ganda saat pengguna menekan ulang.

### 7.9 Koreksi absensi

- Karyawan dapat mengajukan koreksi maksimal 7 hari setelah `work_date`.
- Jenis koreksi: lupa absen masuk, lupa absen keluar, jam salah, lokasi salah.
- Setiap koreksi wajib memiliki alasan, dan bukti opsional berupa gambar.
- Manager atau HR menyetujui atau menolak. Penolakan wajib memiliki catatan.
- Koreksi yang disetujui tidak menimpa punch asli. Server menambahkan adjustment dan menghitung ulang hari tersebut.
- Hari yang sudah masuk periode terkunci tidak dapat dikoreksi tanpa membuka kunci oleh Super Admin.

### 7.10 Cuti dan hari libur

- Cuti memiliki tipe, tanggal mulai, tanggal selesai, alasan, dan lampiran opsional.
- Cuti yang disetujui otomatis menandai hari terkait sebagai `on_leave`.
- Cuti yang diajukan setelah jadwal terbit tidak menghapus jadwal, hanya mengubah status harian.
- Hari libur perusahaan dan nasional diinput HR dan mengalahkan status lain.
- Saldo cuti tahunan tidak dihitung pada MVP. Hanya pencatatan dan persetujuan.

### 7.11 Lembur

- Lembur dihitung dari punch keluar yang melewati jam selesai shift.
- Karyawan dapat mengajukan lembur sebelum atau sesudah bekerja, dengan alasan dan perkiraan durasi.
- Lembur harus disetujui Manager atau HR.
- Lembur yang belum disetujui ditampilkan sebagai usulan, bukan angka final.
- Lembur minimal 30 menit. Di bawah itu tidak dihitung.
- Lembur pada hari kerja, hari libur, dan hari istirahat dicatat terpisah melalui `day_type`.
- Sistem hanya mencatat menit lembur. Perhitungan uang lembur dan pengali upah bukan bagian MVP.

### 7.12 Tukar shift

- Karyawan dapat mengajukan tukar shift dengan rekan di departemen yang sama.
- Pengajuan memuat shift asal, shift tujuan, rekan, dan alasan.
- Kedua pihak harus menyetujui sebelum Manager atau HR menyetujui.
- Sistem memeriksa konflik jadwal dan istirahat minimum sebelum persetujuan akhir.
- Setelah disetujui, jadwal kedua karyawan ditukar dan perubahan masuk audit log.
- Pengajuan ditolak otomatis jika jadwal sudah terbit dan kurang dari 24 jam sebelum shift dimulai.

### 7.13 Notifikasi

- Pengingat 30 menit sebelum shift dimulai.
- Pemberitahuan punch berhasil, punch ditolak, dan punch menunggu sinkronisasi.
- Pemberitahuan pengajuan koreksi, cuti, tukar shift, dan lembur yang menunggu persetujuan.
- Pemberitahuan hasil persetujuan atau penolakan.
- Pengingat HR jika ada karyawan belum absen melewati batas.
- Saluran: dalam aplikasi dan email pada MVP, push notification pada fase Flutter.
- Setiap pengguna dapat mengatur saluran dan jenis notifikasi yang diterima.

### 7.14 Kunci periode

- HR dapat mengunci satu bulan setelah rekap selesai diperiksa.
- Periode terkunci tidak dapat diubah, termasuk oleh koreksi.
- Super Admin dapat membuka kunci dengan alasan wajib dan tercatat di audit log.
- Ekspor payroll hanya tersedia untuk periode terkunci.

### 7.15 Payroll terbatas

#### 7.15.1 Prinsip

- Payroll dibuat dari periode absensi yang sudah dikunci.
- Angka dihitung server, bukan diketik manual satu per satu.
- Setiap baris menyimpan asalnya: rumus, data absensi, atau input manual.
- Run yang sudah disetujui tidak berubah.
- Sistem tidak menghitung PPh 21 dan BPJS otomatis.

#### 7.15.2 Komponen

Pendapatan:

- Gaji pokok, dengan prorata bila karyawan masuk atau keluar di tengah periode.
- Tunjangan tetap.
- Tunjangan kehadiran.
- Upah lembur.
- Pendapatan manual dengan alasan wajib.

Potongan:

- Potongan telat.
- Potongan absen.
- Potongan cuti tidak berbayar.
- Potongan manual, misalnya BPJS, PPh 21, atau pinjaman.

```text
gaji_kotor = gaji_pokok_prorata + tunjangan + upah_lembur + pendapatan_manual
total_potongan = potongan_telat + potongan_absen + potongan_cuti + potongan_manual
gaji_bersih = gaji_kotor - total_potongan
```

#### 7.15.3 Tarif dan rumus

```text
hari_kerja_periode = jumlah hari kerja dalam bulan menurut kalender perusahaan
tarif_harian       = gaji_pokok / hari_kerja_periode
tarif_per_jam      = tarif_harian / jam_kerja_harian
tarif_per_menit    = tarif_per_jam / 60

gaji_pokok_prorata = gaji_pokok x hari_berhak / hari_kerja_periode
potongan_telat     = tarif_per_menit x menit_telat x faktor_telat
potongan_absen     = tarif_harian x hari_absen
potongan_cuti      = tarif_harian x hari_cuti_tidak_berbayar
upah_lembur        = jumlah (menit_lembur / 60 x tarif_per_jam x pengali_hari)
```

Nilai bawaan:

| Pengaturan | Bawaan |
|---|---|
| Jam kerja per hari | 8 |
| Faktor potongan telat | 1.0 |
| Pengali lembur hari kerja | 1.5 |
| Pengali lembur hari libur | 2.0 |
| Pengali lembur hari istirahat | 2.0 |
| Pembulatan | 100 rupiah |
| Tunjangan kehadiran | penuh jika absen 0 dan telat di bawah ambang, jika tidak nol |

Semua nilai dapat diubah HR. Angka bawaan adalah contoh yang wajar, bukan klaim kepatuhan terhadap peraturan ketenagakerjaan.

#### 7.15.4 Urutan proses

```text
1. Kunci periode absensi
2. Buat payroll run berstatus draft
3. Sistem membuat item per karyawan dari snapshot kehadiran dan komponen gaji
4. HR meninjau, menambah baris manual dengan alasan
5. Hitung ulang hanya diizinkan saat draft
6. Ajukan persetujuan
7. Setujui oleh pengguna berbeda dengan pembuat run, dengan konfirmasi ulang, lalu item terkunci
8. Buat slip PDF dan ekspor bank
9. Tandai dibayar setelah transfer dilakukan di luar sistem
```

#### 7.15.5 Snapshot dan revisi

- Item payroll menyimpan snapshot komponen gaji dan rekap kehadiran yang dipakai.
- Perubahan absensi setelah persetujuan tidak mengubah item.
- Untuk mengubah, persetujuan dibatalkan dengan alasan, lalu dibuat revisi bernomor.
- Revisi menyimpan nomor, pembuat, dan perbedaan dari versi sebelumnya.

#### 7.15.6 Batas payroll

- Tidak menghitung PPh 21, BPJS, THR, dan pesangon.
- Tidak mengirim transfer bank.
- Tidak menjamin kepatuhan perpajakan atau ketenagakerjaan.
- Tidak menggantikan konsultasi dengan praktisi payroll.
- Gaji pokok dan tunjangan diinput HR, bukan berasal dari absensi.

### 7.16 Yang tidak diklaim

Sistem ini tidak mengklaim:

- Mencegah pemalsuan lokasi sepenuhnya.
- Memverifikasi identitas melalui wajah.
- Menjamin tidak ada titip absen.
- Menggantikan audit manusia.

Sistem hanya mengurangi peluang dan menyediakan bukti untuk diperiksa.

## 8. Arsitektur teknis

### 8.1 Keputusan stack

| Keputusan | Pilihan | Alasan |
|---|---|---|
| Backend | Laravel 12, PHP 8.3 | Satu basis kode untuk web, API, queue, dan scheduler |
| Admin web | Inertia 2 + React 19 + TypeScript | SPA tanpa API terpisah, tabel dan grafik lebih kuat |
| Gaya | Tailwind CSS 4 + komponen bergaya shadcn/ui | Konsisten, aksesibel, mudah diubah |
| Database | MySQL 8 atau MariaDB 11 | Query laporan dan transaksi matang |
| Auth web | Session Laravel + CSRF | Sederhana dan aman untuk satu domain |
| Auth mobile | Sanctum token | Dipakai pada fase 2 |
| Otorisasi | Spatie Permission + Policy | Peran dan izin per model |
| Antrean | Database queue, Horizon opsional | Cukup untuk MVP |
| Gambar | Intervention Image + disk privat | Kompresi dan kontrol akses |
| Peta | Leaflet + OpenStreetMap | Tanpa biaya API |
| Grafik | Recharts | Ringan dan mudah diakses |
| Tabel | TanStack Table | Filter, urutan, dan paginasi server |
| Form | React Hook Form + Zod | Validasi klien yang sinkron dengan server |
| Tes | Pest, Vitest, Playwright | Unit, komponen, dan alur nyata |

Alternatif yang ditolak:

- **Livewire**: lebih cepat untuk CRUD, tetapi tabel dan grafik interaktif lebih terbatas. Boleh dipakai hanya jika React dibatalkan.
- **SPA terpisah**: menambah dua deploy dan dua konfigurasi auth. Tidak sepadan untuk MVP.
- **Flutter sejak awal**: menambah satu basis kode sebelum aturan bisnis stabil. Ditunda ke fase 2.

### 8.2 Bentuk sistem

```text
Browser admin (Inertia + React)
        |
        v
Laravel routes/web.php  --->  Controller tipis
        |                          |
        |                          v
        |                  Actions dan Services
        |                  (aturan absensi murni)
        |                          |
        v                          v
   Blade root + React        Eloquent / MySQL
        ^                          |
        |                          v
PWA absensi (React)  ---->  Queue, Storage privat, Scheduler

Aplikasi Flutter fase 2 ----> /api/v1 (Sanctum) ---> Actions yang sama
```

Aturan penting: aturan bisnis tidak boleh ditulis di controller atau di komponen React. Semua perhitungan absensi berada di `app/Actions/Attendance` dan diuji dengan unit test.

### 8.3 Struktur folder yang dituju

```text
app/
  Actions/Attendance/
    MapPunchToSchedule.php
    CalculateDailyAttendance.php
    EvaluateGeofence.php
    EvaluateRisk.php
    RegisterDevice.php
    ApplyCorrection.php
  Actions/Scheduling/
    PublishSchedule.php
    DetectScheduleConflicts.php
  Enums/
    AttendanceStatus.php
    PunchType.php
    TrustLevel.php
    CorrectionStatus.php
  Http/Controllers/Web/
  Http/Controllers/Api/V1/
  Http/Requests/
  Http/Resources/
  Models/
  Policies/
  Services/
  Support/Time/
resources/js/
  pages/
  components/
  layouts/
  lib/
  types/
database/
  migrations/
  factories/
  seeders/
tests/
  Unit/Attendance/
  Feature/Attendance/
  Feature/Web/
```

### 8.4 Zona waktu

- Perusahaan memiliki satu zona waktu, default `Asia/Makassar`.
- Kolom waktu disimpan sebagai `timestamp` UTC.
- Kolom tanggal kerja disimpan sebagai `date`, bukan datetime.
- Semua perhitungan memakai objek waktu yang sadar zona, bukan `now()` mentah.
- Tampilan selalu menyebut zona waktu agar tidak menimbulkan salah paham.

## 9. Model data

### 9.1 Tabel

| Tabel | Isi penting |
|---|---|
| `companies` | Nama, alamat, zona waktu, logo |
| `settings` | Kunci dan nilai JSON untuk toleransi, radius, retensi |
| `departments` | Nama dan kode departemen |
| `positions` | Nama jabatan, relasi ke departemen |
| `work_locations` | Nama, alamat, latitude, longitude, radius, aktif |
| `users` | Nama, email, password, aktif, verifikasi, rahasia MFA, kode pemulihan |
| `employees` | Kode karyawan, relasi user, departemen, jabatan, lokasi, atasan, tanggal masuk, status |
| `shifts` | Nama, jam mulai, jam selesai, lintas hari, istirahat, toleransi, warna |
| `schedules` | Karyawan, shift, tanggal kerja, lokasi, status terbit |
| `attendance_days` | Ringkasan harian: status, punch pertama, punch terakhir, menit telat, menit kerja, lembur |
| `attendance_punches` | Setiap punch: tipe, waktu, koordinat, akurasi, jarak, selfie, hash, perangkat, bukti QR, selisih jam, tanda tangan payload, risiko, kunci idempotensi |
| `location_proof_tokens` | Token QR berputar per lokasi, tanda tangan HMAC, masa berlaku, waktu pakai |
| `devices` | Perangkat terdaftar, hash token, platform, status cabut |
| `attendance_corrections` | Pengajuan koreksi, nilai lama dan baru, status, penyetuju |
| `overtime_requests` | Pengajuan lembur, perkiraan durasi, hari kerja atau libur, status |
| `shift_swaps` | Pengajuan tukar shift, rekan, persetujuan kedua pihak, status |
| `leave_types` | Jenis cuti, butuh lampiran, berbayar |
| `leave_requests` | Rentang cuti, alasan, status, penyetuju |
| `holidays` | Tanggal libur nasional dan perusahaan |
| `period_locks` | Bulan terkunci, pengunci, alasan buka |
| `notification_preferences` | Saluran dan jenis notifikasi per pengguna |
| `employee_salaries` | Gaji pokok dan tunjangan tetap per karyawan, berlaku mulai tanggal |
| `payroll_runs` | Periode, status, pembuat, penyetuju, total, nomor revisi |
| `payroll_items` | Snapshot kehadiran dan komponen gaji per karyawan dalam satu run |
| `payroll_item_lines` | Rincian pendapatan dan potongan: jenis, label, kuantitas, tarif, nilai, asal |
| `payroll_settings` | Faktor potongan telat, pengali lembur, pembulatan, ambang tunjangan |
| `audit_logs` | Aktor, aksi, subjek, nilai sebelum dan sesudah, IP, user agent, ID permintaan, hash entri sebelumnya, hash entri |

### 9.2 Indeks wajib

- `attendance_punches.idempotency_key` unik.
- `attendance_days (employee_id, work_date)` unik.
- `schedules (employee_id, work_date)` unik.
- `attendance_punches (employee_id, punched_at)`.
- `attendance_punches (attendance_day_id, type)`.
- `location_proof_tokens (token_hash)` unik dan `(work_location_id, expires_at)`.
- `overtime_requests (employee_id, status)`.
- `shift_swaps (requester_id, status)`.
- `payroll_runs (period, status)`.
- `payroll_items (payroll_run_id, employee_id)` unik.
- `audit_logs (subject_type, subject_id, created_at)`.
- `devices (employee_id, revoked_at)`.

### 9.3 Relasi konseptual

```text
Department 1 --- banyak Employee
Position   1 --- banyak Employee
WorkLocation 1 --- banyak Employee
Employee   1 --- banyak Schedule
Shift      1 --- banyak Schedule
Employee   1 --- banyak AttendanceDay
AttendanceDay 1 --- banyak AttendancePunch
Employee   1 --- banyak Device
Employee   1 --- banyak AttendanceCorrection
Employee   1 --- banyak LeaveRequest
Employee   1 --- banyak OvertimeRequest
Employee   1 --- banyak ShiftSwap
WorkLocation 1 --- banyak LocationProofToken
LeaveType  1 --- banyak LeaveRequest
Employee   1 --- banyak PayrollItem
PayrollRun 1 --- banyak PayrollItem
PayrollItem 1 --- banyak PayrollItemLine
```

## 10. API

### 10.1 Endpoint web Inertia

| Route | Fungsi | Izin |
|---|---|---|
| `GET /dashboard` | Ikhtisar hari ini dan antrean pengecualian | dashboard.view |
| `GET /attendance` | Papan absensi harian | attendance.view.any |
| `GET /attendance/{employee}/{date}` | Detail hari, punch, peta, selfie | policy per objek |
| `GET /schedules` | Papan jadwal mingguan | schedule.view |
| `POST /schedules/publish` | Terbitkan jadwal | schedule.publish |
| `GET /shifts` | Daftar shift | shift.view |
| `GET /employees` | Daftar karyawan | employee.view.any |
| `GET /locations` | Daftar lokasi dan peta | org.view |
| `GET /corrections` | Antrean koreksi | correction.view |
| `POST /corrections/{id}/approve` | Setujui koreksi | correction.approve |
| `GET /leave` | Daftar cuti | leave.view |
| `GET /reports/attendance` | Laporan kehadiran | report.view |
| `GET /reports/payroll` | Rekap payroll | report.payroll |
| `POST /reports/payroll/export` | Ekspor CSV atau XLSX | report.export |
| `GET /payroll` | Daftar payroll run | payroll.view |
| `POST /payroll` | Buat run dari periode terkunci | payroll.manage |
| `GET /payroll/{id}` | Detail run dan item karyawan | payroll.view |
| `POST /payroll/{id}/recalculate` | Hitung ulang saat draft | payroll.manage |
| `POST /payroll/{id}/approve` | Setujui run | payroll.approve |
| `GET /payroll/{id}/payslip/{employee}` | Slip gaji PDF | payroll.view atau policy diri |
| `POST /payroll/{id}/export-bank` | Ekspor daftar transfer | payroll.export |
| `GET /settings/rules` | Pengaturan aturan | settings.manage |
| `GET /audit-logs` | Log audit | audit.view |

Semua route memakai `auth`, `verified`, izin, dan policy objek. Manager hanya mendapat baris timnya, dan `GET /attendance/{employee}/{date}` mengembalikan `404` jika di luar cakupan.

### 10.2 Endpoint mobile

Semua endpoint memakai prefix `/api/v1`. Fase 1 memakai session untuk PWA. Fase 2 menambahkan Sanctum untuk Flutter tanpa mengubah layanan domain.

| Method | Route | Fungsi |
|---|---|---|
| `POST` | `/auth/login` | Login dan pembuatan token perangkat |
| `POST` | `/auth/logout` | Cabut token aktif |
| `GET` | `/me` | Profil dan perangkat aktif |
| `GET` | `/me/today` | Jadwal hari ini dan status punch |
| `GET` | `/me/schedule` | Jadwal rentang tanggal |
| `POST` | `/punches` | Punch masuk atau keluar |
| `GET` | `/locations/{id}/proof-token` | Token QR aktif untuk layar lokasi |
| `GET` | `/me/attendance` | Riwayat bulanan |
| `POST` | `/devices` | Daftarkan perangkat |
| `DELETE` | `/devices/{id}` | Cabut perangkat sendiri |
| `GET` | `/me/leave` | Daftar cuti |
| `POST` | `/leave` | Ajukan cuti |
| `GET` | `/me/overtime` | Daftar pengajuan lembur |
| `POST` | `/overtime` | Ajukan lembur |
| `GET` | `/me/shift-swaps` | Daftar tukar shift |
| `POST` | `/shift-swaps` | Ajukan tukar shift |
| `POST` | `/shift-swaps/{id}/accept` | Setujui sebagai rekan |
| `GET` | `/me/corrections` | Daftar koreksi |
| `POST` | `/corrections` | Ajukan koreksi |
| `GET` | `/me/payslips` | Daftar slip gaji karyawan |

### 10.3 Kontrak punch

Permintaan:

```json
{
  "type": "in",
  "punched_at": "2026-12-05T00:02:11Z",
  "latitude": -8.670458,
  "longitude": 115.212629,
  "accuracy_m": 18,
  "selfie": "file",
  "device_token": "uuid",
  "qr_token": "signed-token",
  "client_time": "2026-12-05T08:02:09+08:00",
  "signature": "hmac",
  "idempotency_key": "uuid",
  "source": "pwa"
}
```

Respons berhasil `201`:

```json
{
  "data": {
    "id": 991,
    "type": "in",
    "punched_at": "2026-12-05T07:02:11+08:00",
    "work_date": "2026-12-05",
    "late_minutes": 2,
    "distance_m": 42,
    "trust_level": "verified",
    "day_status": "late"
  }
}
```

Kode kesalahan:

| Kode | Arti |
|---|---|
| `422` | Di luar geofence, akurasi buruk, QR wajib tidak ada, QR kedaluwarsa, jam menyimpang, atau jadwal tidak ditemukan |
| `409` | Kunci idempotensi dipakai dengan isi berbeda |
| `423` | Perangkat belum terdaftar atau sudah dicabut |
| `429` | Terlalu banyak percobaan |

## 11. Layar

### 11.1 Web

| Layar | Isi utama |
|---|---|
| Masuk | Email, kata sandi, ingat saya, lupa kata sandi |
| Dashboard | Jam besar, ringkasan hari ini, antrean pengecualian, tren 7 hari, status per departemen |
| Papan absensi | Daftar karyawan hari itu, filter status, pencarian, aksi cepat |
| Detail absensi | Garis waktu punch, peta titik absen, selfie, selisih jadwal, riwayat koreksi |
| Jadwal | Kisi mingguan per karyawan, tarik untuk menugaskan, salin minggu, terbitkan |
| Shift | Daftar shift dan editor dengan pratinjau bentang waktu |
| Karyawan | Tabel, filter departemen dan status, detail dengan perangkat terdaftar |
| Lokasi | Peta pemilih titik, slider radius, pratinjau lingkaran, layar QR berputar |
| Koreksi | Kotak masuk dengan tampilan selisih nilai lama dan baru |
| Cuti | Daftar pengajuan, kalender tim, jenis cuti, hari libur |
| Lembur | Daftar pengajuan, persetujuan, rekap menit per hari kerja dan libur |
| Tukar shift | Pengajuan, persetujuan rekan, persetujuan atasan, pemeriksaan konflik |
| Laporan | Ringkasan kehadiran, rekap payroll, ekspor |
| Payroll | Daftar run, rincian item, baris manual, persetujuan, slip PDF, ekspor bank |
| Pengaturan | Aturan absensi, retensi foto, peran, kunci periode |
| Audit | Log yang dapat difilter |

### 11.2 Ponsel

| Layar | Isi utama |
|---|---|
| Beranda | Shift berikutnya, hitung mundur, tombol absen besar, status hari ini |
| Absen | Kamera depan, pratinjau selfie, akurasi dan jarak lokasi, tombol kirim |
| Pindai QR | Pemindai QR lokasi, status token, coba lagi |
| Riwayat | Daftar hari dengan status dan menit telat |
| Jadwal | Kalender bulanan dan detail shift |
| Cuti | Formulir pengajuan dan status |
| Lembur dan tukar shift | Pengajuan, status, persetujuan rekan |
| Slip gaji | Daftar slip dan unduhan PDF |
| Profil | Data karyawan, perangkat aktif, keluar |

### 11.3 Perilaku offline

- Punch yang dikirim tanpa koneksi disimpan di IndexedDB dengan kunci idempotensi.
- Antarmuka menampilkan status "menunggu koneksi" dan tidak berpura-pura berhasil.
- Sinkronisasi dicoba saat koneksi kembali dan saat aplikasi dibuka.
- Antrean maksimal 10 punch atau 24 jam, mana yang lebih dulu.
- Punch yang ditolak server tetap ditampilkan dengan alasan dan opsi mengajukan koreksi.
- Jam pada layar absen tetap memakai waktu server terakhir yang tersinkron, ditandai "perkiraan" saat offline.
- Tombol absen tidak pernah menampilkan status berhasil sebelum server mengonfirmasi.

### 11.4 Dashboard per peran

Dashboard bukan satu layar yang sama untuk semua orang. Setiap peran mendapat pertanyaan yang berbeda, jadi kartu dan aksinya juga berbeda. Aturan umum: satu dashboard menjawab paling banyak tiga pertanyaan, punya satu aksi utama, dan tidak mengulang angka yang sama di dua kartu.

#### 11.4.1 Karyawan

Pertanyaan yang dijawab: "Apa shift saya berikutnya, sudah absen belum, dan ada yang perlu saya urus?"

| Blok | Isi | Aksi utama |
|---|---|---|
| Kartu shift | Shift hari ini atau berikutnya, jam mulai dan selesai, lokasi, hitung mundur | Absen masuk atau keluar |
| Status hari ini | Menit telat, jam masuk dan keluar, status trust punch terakhir | Lihat detail |
| Ringkasan minggu | Hadir, telat, cuti, lembur disetujui dalam satu minggu | Lihat riwayat |
| Perlu tindakan | Koreksi ditolak, lembur menunggu, tukar shift menunggu persetujuan rekan | Buka pengajuan |
| Slip terbaru | Periode dan tombol unduh, hanya jika sudah dirilis | Unduh PDF |

Tombol absen adalah elemen terbesar di layar. Saat di luar radius atau izin lokasi ditolak, kartu shift berubah menjadi panduan perbaikan, bukan pesan error mentah.

#### 11.4.2 Supervisor dan Manager

Pertanyaan yang dijawab: "Siapa di tim saya yang bermasalah hari ini, dan apa yang menunggu keputusan saya?"

| Blok | Isi | Aksi utama |
|---|---|---|
| Papan tim | Anggota tim hari ini dengan status hadir, telat, belum absen, cuti, libur | Buka papan absensi |
| Cakupan shift | Jumlah orang terjadwal versus hadir per shift, sorot shift kurang orang | Lihat jadwal |
| Menunggu persetujuan | Koreksi, cuti, lembur, dan tukar shift dari tim sendiri | Tinjau |
| Kejanggalan tim | Punch `review` atau `blocked`, hari tanpa punch keluar | Periksa |
| Tren tim | Kehadiran tujuh hari terakhir, tanpa grafik dekoratif | Lihat laporan |

Manager hanya melihat timnya. Batas ini ditegakkan di query, bukan hanya disembunyikan di menu.

#### 11.4.3 HR dan Admin

Pertanyaan yang dijawab: "Apakah operasi hari ini sehat, apa yang harus diputuskan, dan apakah periode siap dikunci?"

| Blok | Isi | Aksi utama |
|---|---|---|
| Papan hari ini | Hadir, telat, belum absen, cuti, libur, dengan angka dan persentase | Buka papan |
| Antrean pengecualian | Jumlah `review`, `blocked`, perangkat tidak dikenal, di luar radius | Mulai tinjauan |
| Kesiapan periode | Punch belum lengkap, koreksi terbuka, cuti belum disetujui, status kunci | Kunci periode |
| Status lokasi | Lokasi aktif, token QR kedaluwarsa, lokasi tanpa koordinat | Periksa lokasi |
| Tren dan distribusi | Kehadiran 30 hari, distribusi status, departemen paling bermasalah | Lihat laporan |
| Kesiapan payroll | Periode terkunci terakhir, run draft, run menunggu persetujuan | Buka payroll |

Angka pada dashboard HR harus dapat diklik menuju daftar yang sudah terfilter. Angka tanpa jalan menuju detail dianggap cacat.

#### 11.4.4 Super Admin

Pertanyaan yang dijawab: "Apakah sistem sehat dan apakah ada penyalahgunaan?"

| Blok | Isi |
|---|---|
| Kesehatan sistem | Antrean gagal, job tertunda, waktu respons API terakhir |
| Anomali perangkat | Perangkat dicabut, percobaan daftar berulang, akun dengan banyak perangkat |
| Audit terbaru | Perubahan aturan, kunci periode, ekspor, perubahan gaji |
| Status integrasi | Penyimpanan foto, pengiriman email, antrean |

Blok kesehatan sistem tidak boleh memuat data pribadi karyawan.

#### 11.4.5 Aturan tampilan dashboard

- Setiap kartu punya judul berupa pertanyaan atau pernyataan, bukan label kosong seperti "Statistik".
- Maksimal empat kartu angka pada satu baris, dan hanya jika keempatnya dipakai untuk keputusan.
- Angka besar memakai `tabular-nums` agar tidak bergeser saat diperbarui.
- Waktu pembaruan terakhir ditampilkan. Data di atas 5 menit ditandai "data tertunda".
- Dashboard memuat kerangka (skeleton) per kartu, bukan spinner satu halaman.
- Jika satu blok gagal dimuat, blok lain tetap tampil dengan tombol coba lagi di blok yang gagal.
- Tidak ada animasi berulang, tidak ada angka yang berkedip, tidak ada confetti.

### 11.5 Interaksi papan absensi

Papan absensi adalah layar kerja utama HR. Tujuannya membuat satu hari dapat diperiksa dalam hitungan detik, bukan menampilkan semua kolom yang mungkin.

#### 11.5.1 Susunan baris

| Kolom | Isi | Catatan |
|---|---|---|
| Karyawan | Nama, kode, avatar inisial | Nama lengkap saat baris dibuka |
| Departemen | Nama departemen | Dapat disembunyikan |
| Shift | Nama shift dan jam | Ditandai jika lintas tengah malam |
| Masuk | Jam masuk dan trust | `—` jika belum ada |
| Keluar | Jam keluar dan trust | `—` jika belum ada |
| Telat | Menit telat | Nol ditampilkan netral, bukan hijau |
| Lembur | Menit disetujui | Usulan ditandai terpisah |
| Status | Hadir, telat, absen, cuti, libur, belum absen | Ikon dan teks, bukan warna saja |
| Aksi | Buka detail, minta koreksi, tandai selesai | Menu, bukan deretan ikon |

Kolom dapat diurutkan, disembunyikan, dan disimpan sebagai tampilan tersimpan per pengguna. Urutan bawaan: belum absen, lalu `blocked`, lalu `review`, lalu telat, lalu sisanya.

#### 11.5.2 Filter dan pencarian

- Filter tanggal, departemen, lokasi, shift, status, dan trust.
- Pencarian nama atau kode dengan debounce 300 ms.
- Filter aktif ditampilkan sebagai chip yang dapat dihapus satu per satu.
- Jumlah hasil dan filter aktif tercermin di URL, sehingga tautan dapat dibagikan.
- Tombol "atur ulang filter" selalu tersedia saat ada filter aktif.
- Pilihan filter disimpan di sesi, bukan mengubah data.

#### 11.5.3 Aksi cepat

- Buka detail tanpa meninggalkan halaman, memakai panel samping.
- Minta koreksi dengan alasan terisi otomatis sesuai konteks.
- Tandai sudah ditinjau, dengan catatan wajib jika status `blocked`.
- Pilih beberapa baris untuk aksi massal yang aman: tandai ditinjau, ekspor pilihan.
- Aksi destruktif tidak tersedia massal. Membatalkan punch selalu satu per satu dan tercatat.

Setiap aksi optimistis harus dapat dibatalkan saat gagal, dan pesan galat menyebut baris mana yang gagal.

#### 11.5.4 Pembaruan dan kinerja

- Pembaruan otomatis memakai polling 30 detik pada MVP, bukan soket, agar sederhana dan tahan putus.
- Saat pengguna sedang mengedit atau memfilter, pembaruan otomatis dijeda agar baris tidak melompat.
- Indikator "diperbarui 12 detik lalu" terlihat, dan tombol muat ulang manual tersedia.
- Paginasi server 25 atau 50 baris. Tidak ada memuat seluruh karyawan sekaligus.
- Header tabel tetap terlihat saat menggulir, dan baris padat tetap dapat dibaca pada 1280 px.
- Di layar sempit, tabel berubah menjadi daftar kartu dengan kolom penting saja.

#### 11.5.5 Keadaan khusus

- Baris tanpa jadwal ditandai "tidak terjadwal", bukan dianggap absen.
- Karyawan dengan cuti disetujui tampil cuti, bukan belum absen.
- Hari libur menampilkan papan versi libur dengan aksi terbatas.
- Jika satu lokasi sedang gangguan QR, baris lokasi tersebut diberi penanda, bukan menyembunyikan seluruh papan.

### 11.6 Detail absensi

Detail dibuka sebagai panel samping di desktop dan halaman penuh di ponsel. Isinya harus cukup untuk memutuskan tanpa membuka layar lain.

| Bagian | Isi |
|---|---|
| Kepala | Nama, kode, departemen, tanggal kerja, shift, status harian, trust keseluruhan |
| Rel waktu | Garis waktu vertikal berisi jadwal, punch masuk, istirahat, punch keluar, dan lembur |
| Peta | Titik punch, lingkaran radius, lokasi acuan, dan jarak dalam meter |
| Selfie | Foto dengan overlay waktu dan koordinat, tombol perbesar, tautan unduh berizin |
| Bukti | Akurasi, jarak, perangkat, status token QR, selisih jam, hasil tanda tangan |
| Selisih jadwal | Menit telat, menit pulang cepat, menit lembur, dengan perhitungan yang terlihat |
| Riwayat | Koreksi, persetujuan, dan audit untuk hari tersebut |
| Aksi | Minta koreksi, tandai ditinjau, buka profil karyawan |

Aturan detail:

- Nilai asli dan nilai setelah koreksi ditampilkan berdampingan, tidak saling menimpa.
- Setiap penanda risiko punya penjelasan singkat, bukan hanya kode.
- Peta tidak memuat lokasi lain yang tidak relevan.
- Selfie dimuat dengan placeholder dan tidak disimpan di cache publik.
- Jika bukti tidak tersedia, bagian tersebut menulis "tidak ada bukti", bukan kosong tanpa penjelasan.

### 11.7 Keadaan kosong, memuat, galat, dan izin

Keadaan ini sering dilupakan dan membuat aplikasi terasa belum jadi. Semua layar wajib mendefinisikannya.

| Keadaan | Perilaku |
|---|---|
| Memuat awal | Kerangka sesuai bentuk konten, bukan spinner penuh layar |
| Memuat ulang | Konten lama tetap tampil dengan indikator tipis di atas |
| Kosong karena belum ada data | Judul, satu kalimat penjelas, dan aksi yang relevan |
| Kosong karena filter | Sebut filter yang aktif dan tombol atur ulang |
| Galat jaringan | Pesan jelas, tombol coba lagi, data terakhir tetap terlihat bila ada |
| Galat server | Kode kejadian untuk dilaporkan, tanpa membocorkan detail internal |
| Tidak punya izin | Jelaskan peran yang dibutuhkan, jangan tampilkan tombol yang akan gagal |
| Sesi kedaluwarsa | Arahkan masuk kembali dan kembalikan ke halaman semula |
| Data tertunda | Tandai waktu data dan risiko keputusan berdasarkan data lama |
| Offline | Status offline terlihat, aksi tulis dinonaktifkan atau diantrekan sesuai aturan |
| Aksi berhasil | Konfirmasi singkat, dapat dibatalkan bila memungkinkan |
| Aksi gagal | Sebut penyebab yang dapat ditindaklanjuti, bukan "terjadi kesalahan" |

Ketentuan tambahan:

- Tombol yang tidak diizinkan tidak dirender, bukan hanya dinonaktifkan tanpa alasan.
- Pesan galat validasi menempel pada kolomnya, bukan hanya di atas formulir.
- Konfirmasi destruktif menyebut akibat spesifik, misalnya "membuka kunci periode akan mengizinkan koreksi".
- Tidak ada keadaan yang menampilkan angka nol palsu saat data sebenarnya gagal dimuat.
- Setiap keadaan diuji di E2E, bukan hanya keadaan bahagia.

## 12. Arah desain

### 12.1 Karakter

Ruangan kontrol yang tenang dan presisi. Bukan dashboard penuh warna, bukan pula antarmuka kaku. Kesan yang dituju: alat kerja yang dipercaya.

`Dial: ENERGY 2 / RHYTHM 2 / MOTION 1`

### 12.2 Sistem visual

- **Netral**: abu hangat netral, bukan biru korporat generik.
- **Aksen**: kobalt tunggal, dipakai kurang dari 5 persen layar, hanya untuk aksi utama dan item aktif.
- **Semantik**: hadir hijau, telat amber, absen merah, cuti abu-biru. Status tidak boleh dibedakan hanya dengan warna.
- **Tipografi**: satu keluarga sans untuk antarmuka, satu mono untuk waktu dan angka. Angka memakai `tabular-nums`.
- **Skala**: 12, 14, 16, 18, 20, 24, 30, 36.
- **Radius**: 8 untuk kontrol, 12 untuk kartu, 16 untuk panel.
- **Batas**: garis tipis 1px, bukan bayangan tebal.
- **Gerak**: 120 sampai 200 ms, hanya untuk umpan balik. Tidak ada animasi berulang.
- **Tema**: terang dan gelap, keduanya diuji kontras.

### 12.3 Ciri khas

Satu motif: **rel waktu**. Garis vertikal tipis dengan tanda jam, dipakai pada dashboard, detail absensi, dan papan jadwal. Motif ini yang membuat layar mudah dikenali dan bukan template.

### 12.4 Batasan desain

- Tidak ada gradien pada permukaan, teks bergradien, atau cahaya neon.
- Tidak ada kartu statistik empat kolom tanpa alasan.
- Fokus dashboard adalah papan hari ini, bukan kumpulan angka.
- Setiap grafik menjawab satu pertanyaan yang tertulis di judulnya.

## 13. Kebutuhan nonfungsional

| Aspek | Ketentuan |
|---|---|
| Skala data | 2.000 karyawan aktif, 60.000 punch per bulan |
| Puncak | 1.000 punch dalam 10 menit pada jam masuk |
| Kinerja | Respons API p95 di bawah 300 ms pada beban puncak |
| Antrean | Punch masuk antrean pemrosesan foto, respons tidak menunggu kompresi |
| Penyimpanan | Perkiraan 120 MB foto per bulan pada retensi 90 hari |
| Muat awal | Halaman utama di bawah 2,5 detik pada jaringan 4G |
| Paginasi | Server-side, 25 atau 50 baris |
| Aksesibilitas | WCAG 2.2 AA, target sentuh 44 px, fokus terlihat |
| Responsif | Layar 360 px sampai 1920 px |
| Bahasa | Indonesia sebagai bahasa utama, struktur siap untuk Inggris |
| Waktu | Semua perhitungan sadar zona waktu perusahaan |
| Retensi | Foto selfie 90 hari, dapat diubah, data absensi disimpan |
| Retensi audit | Minimal 12 bulan, tambah saja |
| Cadangan | Harian, terenkripsi, disimpan 30 hari, lokasi terpisah |
| RPO dan RTO | RPO 24 jam, RTO 4 jam, target internal |
| Ketersediaan | Target 99,5 persen per bulan, bukan SLA |
| Sesi | Admin 30 menit tidak aktif, karyawan 8 jam tidak aktif |
| Kata sandi | Minimal 12 karakter, hash Argon2id atau bcrypt |
| MFA | Wajib untuk Super Admin, HR Admin, dan penyetuju payroll |
| Observabilitas | Log terstruktur, failed jobs dipantau, error tracker |
| Keamanan | HTTPS wajib, TLS 1.2 atau lebih, header keamanan, CSP |

## 14. Keamanan dan privasi

Bagian ini adalah target hardening untuk MVP. Statusnya "dirancang dan diuji", bukan "bersertifikat". Klaim sertifikasi hanya boleh ditulis setelah ada audit pihak ketiga.

### 14.1 Model ancaman

Yang dipertahankan:

| Ancaman | Contoh | Kontrol utama |
|---|---|---|
| Pencurian kredensial | Password ditebak atau bocor | Throttle, MFA, deteksi login gagal |
| Session hijacking | Cookie dicuri | Cookie aman, rotasi sesi, HTTPS |
| IDOR | Mengganti `employee_id` di URL | Policy, query scope, tes otomatis |
| Privilege escalation | Karyawan mengubah peran sendiri | Izin server, `role.manage` terbatas |
| Replay punch | Payload sah dikirim ulang | Idempotensi, nonce, batas waktu |
| GPS palsu | Mock location | Bukti berlapis, deteksi native fase 2 |
| QR relay | QR difoto dan dikirim | Token 30 detik, selfie, perangkat, tinjauan |
| Manipulasi offline | Antrean lokal diubah | Tanda tangan payload dan validasi server |
| Kebocoran selfie | URL publik mudah ditebak | Disk privat, signed URL pendek |
| Kebocoran ekspor | CSV berisi gaji tersebar | Izin, audit, watermark, pencegahan CSV injection |
| Penyalahgunaan insider | HR mengubah data tanpa jejak | Pemisahan tugas, audit, tinjauan akses |
| Perangkat hilang | Token perangkat dipakai | Pencabutan, batas perangkat, sesi berakhir |
| Dependensi rentan | Paket usang | Audit dependensi dan pembaruan terjadwal |

Di luar jaminan:

- Penyerang dengan akses penuh ke server dan database.
- Root/jailbreak dengan pemalsuan tingkat sistem yang tidak terdeteksi.
- Pemaksaan fisik terhadap karyawan.
- Serangan berskala negara.
- Kebocoran dari pihak ketiga yang tidak dikendalikan sistem.

Kontrol mengurangi risiko, bukan menghilangkannya.

### 14.2 Autentikasi

- Kata sandi minimal 12 karakter dan maksimal 128 karakter. Tidak ada aturan komposisi yang memaksa simbol, tetapi kata sandi umum dan bocor ditolak bila layanan pemeriksaan tersedia.
- Hash memakai Argon2id bila tersedia, jika tidak bcrypt dengan cost yang layak.
- Email harus terverifikasi sebelum akun aktif.
- Pesan gagal login bersifat umum, tidak membocorkan apakah email terdaftar.
- Throttle login 5 percobaan per menit per kombinasi email dan IP, serta 20 percobaan per menit per IP. Setelah 10 kegagalan, akun dikunci sementara 15 menit.
- ID sesi diperbarui setelah login, logout, perubahan kata sandi, dan perubahan peran.
- Cookie sesi memakai `HttpOnly`, `Secure`, dan `SameSite=Lax`. Sesi disimpan terenkripsi.
- Sesi admin kedaluwarsa setelah 30 menit tidak aktif. Sesi karyawan 8 jam tidak aktif. Batas absolut 12 jam untuk admin.
- "Ingat saya" berlaku 30 hari, dapat dicabut, dan tidak tersedia untuk peran dengan izin payroll.
- Logout semua perangkat tersedia untuk Super Admin dan HR Admin.
- MFA berbasis TOTP wajib untuk Super Admin, HR Admin, dan penyetuju payroll. Opsional untuk Manager dan Karyawan.
- Kode pemulihan MFA dibuat sekali, disimpan sebagai hash, dan ditampilkan satu kali.
- Reset kata sandi memakai token sekali pakai berumur 60 menit. Setelah reset, semua sesi lain diakhiri. Respons lupa kata sandi selalu sama, tidak membocorkan apakah email terdaftar.
- Kata sandi dan token tidak pernah ditulis ke log, error tracker, atau audit.

### 14.3 Otorisasi

- Setiap route memakai `auth`, `verified`, dan izin yang sesuai.
- Setiap model memiliki Policy. Tidak ada pengecekan izin yang hanya ditulis di komponen React.
- Query daftar memakai scope, bukan filter setelah data diambil.
- `employee_id` pada punch, koreksi, cuti, dan lembur selalu diambil dari pengguna yang login, bukan dari body permintaan.
- Mass assignment dikunci dengan `$fillable` dan FormRequest.
- Objek di luar cakupan mengembalikan `404`, bukan `403`, agar keberadaan data tidak bocor.
- Perubahan peran dan izin langsung berlaku dan menghapus cache izin.
- Super Admin tidak dapat melakukan punch atas nama karyawan dan tidak dapat menonaktifkan Super Admin terakhir.
- Aksi sensitif meminta konfirmasi ulang kata sandi atau TOTP: menyetujui payroll, membuka kunci periode, mengubah gaji, dan mengubah peran.
- Tidak ada persetujuan atas pengajuan sendiri.
- Setiap tes fitur menyertakan kasus IDOR dan kasus peran yang tidak berhak.
- Panel admin dapat dibatasi dengan allowlist IP di produksi. Fitur ini opsional dan tidak boleh mengunci akses darurat.

### 14.4 Validasi input dan unggahan

- Semua input divalidasi di server dengan FormRequest. Validasi klien hanya untuk kenyamanan.
- Query memakai Eloquent atau query builder dengan parameter binding. Tidak ada input pengguna yang masuk ke SQL mentah.
- React meng-escape teks secara default. `dangerouslySetInnerHTML` dilarang tanpa sanitasi.
- Unggahan selfie dibatasi 5 MB, hanya JPEG, PNG, atau WebP, dan diperiksa dengan pembacaan gambar sebenarnya, bukan hanya ekstensi.
- Gambar di-decode dan di-encode ulang untuk membuang EXIF dan payload tersembunyi. Nama berkas diacak.
- Berkas disimpan di disk privat dan tidak dapat dieksekusi.
- Koordinat divalidasi pada rentang latitude -90 sampai 90 dan longitude -180 sampai 180.
- Token QR diperiksa tanda tangan HMAC, masa berlaku, dan status pakai, memakai perbandingan waktu konstan.
- Kunci idempotensi harus UUID dan tidak boleh dipakai ulang dengan isi berbeda.
- Redirect setelah login hanya menuju path internal, bukan URL eksternal.
- Server tidak mengambil URL yang diberikan pengguna. Jika fitur semacam itu ditambahkan, wajib memakai allowlist untuk mencegah SSRF.
- Isi CSV yang diekspor diberi perlindungan dari formula injection untuk sel yang dimulai dengan `=`, `+`, `-`, atau `@`.

### 14.5 Header dan keamanan browser

- HTTPS wajib. HTTP dialihkan ke HTTPS.
- HSTS minimal satu tahun setelah domain stabil.
- TLS minimal 1.2, disarankan 1.3.
- CSP dengan nonce untuk script, `default-src 'self'`, `object-src 'none'`, `base-uri 'self'`, `frame-ancestors 'none'`, dan `form-action 'self'`.
- `X-Content-Type-Options: nosniff`.
- `Referrer-Policy: strict-origin-when-cross-origin`.
- `Permissions-Policy: camera=(self), geolocation=(self), microphone=()`.
- CSRF token untuk semua permintaan web yang mengubah data.
- CORS hanya untuk origin yang diizinkan. Wildcard tidak boleh dipakai bersama kredensial.
- Konfigurasi trusted proxy benar agar IP asli dipakai untuk rate limit dan audit.
- Halaman sensitif memakai `Cache-Control: no-store`.
- Signed URL selfie berlaku 5 menit dan terikat pada berkas serta pengguna yang berhak.
- Data sensitif tidak disimpan di `localStorage`. Token sesi berada di cookie `HttpOnly`, bukan di JavaScript.
- Token perangkat di PWA disimpan di penyimpanan yang tersedia, dengan catatan bahwa PWA tidak memiliki secure enclave seperti aplikasi native.

### 14.6 Keamanan API dan perangkat

- Sanctum token memiliki abilities, masa berlaku, dan dapat dicabut.
- Token perangkat disimpan sebagai hash dan hanya ditampilkan sekali saat pendaftaran.
- Payload punch ditandatangani HMAC memakai token perangkat.
- Permintaan punch memuat timestamp dan nonce. Permintaan di luar jendela 5 menit ditolak.
- Idempotensi mencegah pengiriman ulang yang sah menjadi punch ganda.
- Batas laju:

| Aksi | Batas |
|---|---|
| Login | 5 per menit per email dan IP |
| Punch | 12 per menit per karyawan, 20 per menit per perangkat |
| Token QR | 30 per menit per lokasi |
| Ekspor laporan | 5 per jam per pengguna |
| Endpoint baca umum | 120 per menit per pengguna |

- Respons `429` menyertakan `Retry-After`.
- Pencabutan perangkat mengakhiri sesi dan menolak token tersebut pada permintaan berikutnya.
- Endpoint mobile hanya mengembalikan field yang dibutuhkan layar. Gaji tidak pernah masuk ke endpoint umum.
- Sertifikat pinning dan attestation perangkat baru tersedia pada aplikasi native fase 2, bukan pada PWA.

### 14.7 Perlindungan data

Klasifikasi data yang dipakai:

| Kelas | Contoh | Perlakuan |
|---|---|---|
| Publik | Nama perusahaan, halaman informasi | Boleh terbuka |
| Internal | Jadwal kerja, daftar departemen | Login diperlukan |
| Rahasia | Absensi, lokasi, selfie, perangkat, koreksi | Izin dan cakupan data, signed URL |
| Sangat rahasia | Gaji, slip, payroll, kredensial, audit | Izin payroll atau audit, konfirmasi ulang, ekspor dibatasi |

- Data dalam perjalanan dilindungi TLS. Data saat istirahat mengandalkan enkripsi disk penyedia atau server.
- Cadangan dienkripsi AES-256 dan disimpan terpisah dari server aplikasi.
- Selfie berada di disk privat. Tidak ada bucket publik.
- Gaji dan payroll hanya dapat diakses izin payroll. Manager tidak melihat gaji tim.
- Data pribadi diminimalkan: tidak ada template wajah, sidik jari, alamat rumah, atau data keluarga pada MVP.
- Log tidak memuat kata sandi, token, isi cookie, atau koordinat lengkap di tingkat yang dapat diakses semua admin.
- Ekspor diberi penanda pengguna, waktu, dan periode pada nama berkas serta isi.
- Retensi selfie 90 hari. Retensi audit minimal 12 bulan. Retensi payroll mengikuti kebijakan perusahaan dan tidak dihapus otomatis.
- Penghapusan data pribadi dilakukan dengan anonimisasi setelah masa retensi, sambil mempertahankan agregat untuk laporan.
- Kredensial database aplikasi, migrasi, dan cadangan memakai akun terpisah dengan hak minimum.
- Data tidak dijual atau dipakai untuk iklan. Penggunaan di luar absensi dan payroll harus melalui kebijakan perusahaan.

### 14.8 Audit dan pemantauan

- Log audit bersifat tambah saja. Tidak ada endpoint ubah atau hapus.
- Setiap entri memuat aktor, aksi, subjek, nilai sebelum dan sesudah yang sudah disunting, IP, user agent, ID permintaan, dan waktu.
- Setiap entri menyimpan hash entri sebelumnya sehingga perubahan atau penghapusan dapat dideteksi.
- Yang dicatat: login berhasil dan gagal, logout, perubahan kata sandi, perubahan peran, perubahan izin, CRUD karyawan, penerbitan jadwal, punch diterima dan ditolak, koreksi, cuti, lembur, tukar shift, payroll dibuat dan disetujui, revisi payroll, ekspor, pencabutan perangkat, perubahan pengaturan, kunci dan buka kunci periode, perubahan gaji, serta akses selfie oleh peran selain pemilik.
- Peringatan otomatis untuk: 10 login gagal berturut-turut, ekspor payroll di luar jam kerja, perubahan peran, buka kunci periode, dan lonjakan punch ditolak pada satu lokasi.
- Auditor dapat memfilter dan mengekspor log audit. Ekspor audit juga tercatat.
- Log aplikasi dan log audit dipisahkan. Log aplikasi tidak boleh menjadi satu-satunya bukti.
- Akses ke log audit dibatasi dan tidak dapat diubah oleh HR biasa.

### 14.9 Rahasia dan dependensi

- Rahasia hanya di `.env` atau secret manager. Tidak ada di repo, build artifact, atau kode React.
- `APP_KEY` memiliki prosedur rotasi dan cadangan aman.
- `APP_DEBUG=false` di produksi. Halaman galat tidak menampilkan stack trace.
- `composer audit` dan `npm audit` dijalankan di CI. Dependabot atau Renovate aktif.
- Lockfile di-commit. Versi dependensi utama dipin.
- Pemindaian rahasia di CI, misalnya gitleaks.
- Akun database dan storage memakai hak minimum. Tidak memakai akun root untuk aplikasi.
- Lingkungan staging dan produksi memakai rahasia berbeda.
- Direktori listing dimatikan dan route yang tidak dipakai dihapus.
- Saluran pelaporan kerentanan tersedia dan tercatat. Perbaikan kritis ditargetkan selesai dalam 7 hari.
- Analisis statis PHPStan atau Larastan dijalankan di CI.
- Branch utama dilindungi. Perubahan melalui pull request dan minimal satu tinjauan.
- Domain email notifikasi memakai SPF, DKIM, dan DMARC agar tidak mudah dipalsukan.

### 14.10 Cadangan dan pemulihan

- Cadangan database dan storage setiap hari, terenkripsi, dan disimpan di lokasi terpisah.
- Retensi cadangan 30 hari.
- Target RPO 24 jam dan RTO 4 jam untuk MVP. Angka ini target internal, bukan SLA.
- Uji pemulihan dilakukan sebelum rilis dan setiap kuartal.
- Pemulihan diuji di lingkungan terpisah, bukan langsung di produksi.
- Akses ke cadangan dibatasi dan dicatat.
- Runbook pemulihan memuat langkah, kontak, dan estimasi waktu.

### 14.11 Respons insiden

- Setiap insiden memiliki tingkat: rendah, sedang, tinggi, kritis.
- Pemilik insiden dan kontak darurat ditentukan sebelum rilis.
- Tindakan awal: hentikan dampak, cabut sesi dan token, nonaktifkan akun bila perlu, putar kunci yang terdampak.
- Bukti dijaga: log audit, log aplikasi, dan snapshot database.
- Komunikasi ke pengguna dan manajemen mengikuti kebijakan perusahaan. Untuk insiden data pribadi, konsultasikan kewajiban pelaporan dengan penasihat hukum.
- Postmortem tanpa mencari kambing hitam, dengan daftar perbaikan dan tenggat.
- Simulasi tabletop dilakukan sekali sebelum rilis.

### 14.12 Privasi karyawan

- Sebelum absen pertama, karyawan melihat pemberitahuan: data apa yang diambil, untuk apa, siapa yang dapat melihat, dan berapa lama disimpan.
- Persetujuan disimpan bersama versi teks dan waktunya.
- Lokasi hanya diambil saat karyawan menekan tombol absen atau memindai QR, bukan pelacakan latar terus-menerus.
- Tidak ada pengenalan wajah dan tidak ada template biometrik pada MVP.
- Karyawan dapat melihat data absensinya sendiri dan mengajukan koreksi.
- Permintaan akses dan koreksi data pribadi memiliki alur dan tenggat yang jelas.
- Pihak ketiga yang memproses data, misalnya penyedia email dan storage, dicatat di dokumentasi privasi.
- Retensi dan penghapusan dijalankan otomatis dan hasilnya dicatat.
- Keputusan disiplin tidak boleh bergantung pada satu penanda otomatis tanpa tinjauan manusia.

### 14.13 Yang tidak diklaim

- Belum ada uji penetrasi pihak ketiga.
- Belum ada sertifikasi ISO 27001, SOC 2, atau audit UU PDP.
- Tidak menjamin kebal terhadap insider dengan akses database.
- Tidak ada attestation perangkat native pada PWA.
- Tidak ada DLP, SIEM, atau SOC 24 jam.
- Tidak ada jaminan penuh terhadap pemalsuan lokasi.
- Dokumen ini bukan nasihat hukum.

Keamanan di sini adalah pengurangan risiko berlapis dengan bukti yang dapat diperiksa, bukan jaminan mutlak.

## 15. Pengujian

### Unit

- Perhitungan telat, pulang cepat, lembur, dan durasi kerja.
- Shift lintas tengah malam.
- Punch ganda dan pasangan masuk keluar.
- Pemetaan punch ke jadwal.
- Haversine dan evaluasi radius.
- Prioritas status harian.
- Deteksi konflik jadwal dan istirahat minimum.

Target minimal 60 kasus unit untuk mesin aturan.

### Feature

- Punch berhasil, ditolak, dan idempoten.
- Batas perangkat.
- Koreksi: ajukan, setujui, tolak, terapkan.
- Cuti mengubah status harian.
- Izin per peran dan matriks izin lengkap.
- IDOR: setiap peran mencoba membuka data peran lain dan mendapat `404` atau `403`.
- Persetujuan pengajuan sendiri ditolak.
- MFA wajib untuk peran istimewa dan kode pemulihan berfungsi.
- Sesi berakhir setelah tidak aktif dan setelah kata sandi diubah.
- CSRF, rate limit, dan validasi unggahan.
- Ekspor payroll dan kunci periode.
- Audit log tidak dapat diubah, dihapus, atau dilewati.
- Signed URL selfie kedaluwarsa dan tidak dapat dipakai ulang.

### End-to-end

- Login, absen, lihat riwayat.
- Ajukan koreksi, setujui di web.
- Buat jadwal, terbitkan, absen, periksa laporan.

### Kualitas kode

- Pint, ESLint, TypeScript tanpa error.
- Build produksi berhasil.
- Tidak ada data rahasia di repo.

## 16. Deployment

- VPS dengan Nginx, PHP-FPM 8.3, MySQL 8.
- Queue worker melalui Supervisor.
- Scheduler melalui cron setiap menit.
- Storage privat lokal untuk MVP, S3 kompatibel untuk produksi.
- HTTPS wajib, TLS 1.2 atau lebih, HSTS setelah domain stabil.
- Staging terpisah dengan data demo dan rahasia berbeda.
- Migrasi dijalankan dengan mode aman, bukan `fresh`.
- `APP_DEBUG=false` dan halaman galat generik di produksi.
- Backup harian terenkripsi dan uji pemulihan sekali sebelum rilis.
- Checklist keamanan deploy: header, CSP, cookie, rate limit, izin direktori, dan akun database hak minimum.
- Health check, error tracker, dan pemantauan antrean aktif.
- Runbook insiden dan pemulihan tersedia sebelum rilis.

## 17. Data demo

Data demo harus cukup untuk memperlihatkan semua keadaan, bukan hanya keadaan bahagia.

- 1 perusahaan, zona waktu `Asia/Makassar`.
- 5 departemen.
- 120 karyawan aktif, 3 nonaktif.
- 3 lokasi kerja dengan radius berbeda.
- 6 shift, termasuk satu shift lintas tengah malam.
- Jadwal 3 bulan ke belakang dan 2 minggu ke depan.
- Riwayat absensi 3 bulan dengan variasi: tepat waktu, telat, absen, cuti, lembur, punch di luar radius, perangkat tidak dikenal.
- 8 pengajuan koreksi dengan status berbeda.
- 12 hari libur.
- 2 payroll run: satu berstatus draft dan satu sudah disetujui.
- Slip gaji contoh untuk beberapa karyawan.
- Akun demo untuk setiap peran.

Semua nama pada data demo adalah fiktif dan ditandai sebagai data contoh.

## 18. Roadmap

| Fase | Fokus | Durasi |
|---|---|---|
| 0 | Persiapan repo, CI, konvensi | 2 hari |
| 1 | Fondasi data, auth, peran, kerangka UI | 1 minggu |
| 2 | Master data: departemen, jabatan, lokasi, karyawan | 1 minggu |
| 3 | Shift, jadwal, penerbitan, konflik | 1 minggu |
| 4 | Mesin aturan absensi dan unit test | 4 hari |
| 5 | Punch, PWA, kamera, GPS, QR lokasi, antrean offline | 1 minggu |
| 6 | Koreksi, cuti, hari libur, lembur, tukar shift | 5 hari |
| 7 | Dashboard, notifikasi, laporan, ekspor payroll | 5 hari |
| 8 | Risiko, audit, kunci periode | 4 hari |
| 9 | E2E, aksesibilitas, performa, data demo | 4 hari |
| 10 | Deploy, dokumentasi, skrip demo | 3 hari |
| 13 | Payroll terbatas dan slip gaji | 3 sampai 4 minggu |

Fase 2 opsional setelah MVP stabil: aplikasi Flutter dengan deteksi mock location native dan OTP perangkat baru.

Payroll dikerjakan setelah absensi stabil dan periode dapat dikunci. Jangan memulai payroll sebelum aturan kehadiran lulus pengujian.

## 19. Risiko

| Risiko | Dampak | Mitigasi |
|---|---|---|
| GPS melayang di dalam gedung | Punch ditolak padahal valid | Radius per lokasi, toleransi akurasi, jalur review |
| Klaim keamanan berlebihan | Kredibilitas jatuh saat ditanya | Bahasa yang tepat di UI dan portofolio |
| Shift lintas tengah malam | Rekap salah | `work_date` eksplisit dan unit test |
| Antrean offline ganda | Data dobel | Idempotensi dan indeks unik |
| Data pribadi | Risiko hukum | Minimalkan data, retensi, persetujuan |
| Scope membengkak | Proyek tidak selesai | Non-goals ditulis dan dijaga |
| PWA tidak bisa deteksi mock location | Klaim "ketat" lemah | Deteksi tersedia di fase Flutter, jelaskan batasannya |
| QR difoto lalu dikirim dalam 30 detik | Titip absen | QR bukan bukti tunggal, gabung selfie, perangkat, dan tinjauan |
| Beban puncak jam masuk | Server lambat atau gagal | Indeks, antrean foto, uji beban 1.000 punch per 10 menit |
| Izin kamera atau lokasi ditolak | Karyawan tidak bisa absen | Deteksi dini, panduan izin, jalur koreksi |
| Payroll dianggap patuh pajak | Risiko hukum dan kredibilitas | PPh 21 dan BPJS manual, batasan ditulis di UI dan dokumen |

## 20. Pertanyaan terbuka dan default yang dipakai

| Pertanyaan | Default sementara |
|---|---|
| Zona waktu perusahaan | `Asia/Makassar` |
| Radius lokasi | 150 meter |
| Toleransi telat | 10 menit |
| Toleransi pulang cepat | 5 menit |
| Batas tidak hadir | 120 menit |
| Jendela punch | 120 menit sebelum, 240 menit sesudah |
| Maksimal perangkat | 2 |
| Jendela koreksi | 7 hari |
| Retensi selfie | 90 hari |
| Minimum lembur | 30 menit |
| Jam kerja per hari untuk payroll | 8 |
| Faktor potongan telat | 1.0 |
| Pengali lembur hari kerja | 1.5 |
| Pembulatan payroll | 100 rupiah |

Default ini disimpan di tabel pengaturan dan dapat diubah HR tanpa deploy.

## 21. Definisi selesai MVP

MVP dianggap selesai jika seluruh poin berikut terpenuhi:

1. Karyawan dapat absen masuk dan keluar dari ponsel dengan selfie dan validasi lokasi.
2. Server menghitung status harian, telat, pulang cepat, dan lembur sesuai bagian 7.
3. Shift lintas tengah malam dihitung benar dan diuji.
4. Punch ganda tidak mungkin terjadi.
5. QR lokasi berputar berfungsi pada mode ketat, dan jam perangkat yang menyimpang ditolak.
6. HR dapat melihat papan absensi harian dan antrean pengecualian.
7. Koreksi dapat diajukan, disetujui, dan diterapkan dengan audit log.
8. Cuti dan hari libur mengubah status harian.
9. Lembur dan tukar shift memiliki alur pengajuan dan persetujuan.
10. Notifikasi pengingat shift dan hasil persetujuan terkirim.
11. Rekap payroll dapat diekspor untuk periode terkunci.
12. Payroll run dapat dibuat dari periode terkunci, dan setiap baris menampilkan asal nilainya.
13. Persetujuan payroll mengunci item, dan slip PDF serta ekspor bank tersedia.
14. Seluruh izin diuji, bukan hanya disembunyikan di menu.
15. Matriks izin, cakupan data, dan IDOR lulus untuk setiap peran.
16. MFA aktif untuk Super Admin, HR Admin, dan penyetuju payroll.
17. Header keamanan, cookie, CSRF, dan rate limit terverifikasi.
18. Audit log tidak dapat diubah dan rantai hash valid.
19. Backup terenkripsi dan uji pemulihan lulus.
20. Tidak ada temuan kritis atau tinggi yang terbuka dari tinjauan keamanan internal.
21. Uji beban 1.000 punch dalam 10 menit lulus.
22. Build produksi dan seluruh tes lulus.
23. Data demo mencakup semua keadaan penting.
24. Dokumentasi setup dan skrip demo tersedia.
25. Tidak ada klaim keamanan atau kepatuhan pajak yang tidak sesuai implementasi.

## 22. Kesiapan dan celah yang disadari

Bagian ini ditulis agar dokumen tidak terlihat lebih matang daripada kenyataan. Tujuannya dua: memberi batas kerja yang jelas, dan menyiapkan jawaban jujur saat ditanya.

### 22.1 Status kesiapan per area

| Area | Status dokumen | Catatan |
|---|---|---|
| Aturan absensi | siap dibangun | Rumus, status, dan kasus tepi sudah ditulis |
| Bukti lokasi | siap dibangun | GPS, QR, dan perangkat masuk MVP, WiFi dan BLE fase lanjut |
| Dashboard dan papan | siap dibangun | Peran, kolom, aksi, dan keadaan sudah didefinisikan |
| Koreksi, cuti, lembur, tukar shift | siap dibangun | Alur persetujuan jelas |
| Payroll terbatas | siap dibangun, batas jelas | Pajak dan BPJS di luar cakupan |
| Hak akses | siap dibangun | Daftar izin, cakupan data, pemisahan tugas, tes IDOR |
| Keamanan | dirancang, belum diuji pihak ketiga | MFA, sesi, CSP, audit hash chain, rate limit |
| Privasi | dirancang | Persetujuan, retensi, akses data pribadi |
| Kepatuhan formal | belum | Tidak ada sertifikasi atau audit hukum |
| Skala | target terukur | 2.000 karyawan, 1.000 punch per 10 menit, belum diuji nyata |
| Operasi produksi | sebagian | Backup dan pemantauan dirancang, runbook belum diuji |

Dokumen ini cukup untuk membangun MVP yang aman secara dasar, dapat didemokan, dan diuji. Dokumen ini belum cukup untuk menggantikan vendor enterprise tanpa audit, uji penetrasi, dan pekerjaan kepatuhan.

### 22.2 Celah fungsional yang disadari

| Celah | Dampak | Rencana |
|---|---|---|
| Kerja dari rumah dan hybrid | Absensi berbasis lokasi tidak berlaku | Belum dicakup. Butuh mode `remote` dengan bukti berbeda |
| Kerja lapangan dan kunjungan klien | Karyawan tidak punya lokasi tetap | Butuh geofence sementara atau absen berbasis tugas |
| Banyak cabang dengan hierarki | Persetujuan dan laporan lintas cabang | Model organisasi masih satu tingkat departemen |
| Pola shift rotasi kompleks | Pola 2-2-3 atau rotasi mingguan otomatis | Baru mendukung shift berulang sederhana |
| Delegasi persetujuan | Atasan cuti membuat pengajuan macet | Belum ada delegasi dan pengganti sementara |
| Impor massal karyawan | Onboarding 2.000 orang manual | Butuh impor CSV dengan validasi dan pratinjau |
| SSO, SAML/OIDC, dan SCIM | Login dan akun terpisah dari direktori kantor | Belum ada. Baru autentikasi lokal |
| Peran kustom dan izin per field | Perusahaan punya aturan unik | Peran masih bawaan, gaji sudah dipisah |
| SIEM, WAF, dan DLP | Deteksi serangan dan kebocoran belum otomatis | Belum ada. Baru log dan peringatan dasar |
| Uji penetrasi dan sertifikasi | Klaim keamanan belum diverifikasi pihak ketiga | Direncanakan sebelum klaim publik |
| Legal hold dan e-discovery | Penanganan sengketa dan audit hukum | Belum ada |
| DPIA, DPA, dan kajian privasi formal | Kepatuhan privasi belum terbukti | Butuh penasihat hukum dan dokumentasi |
| Multi-perusahaan dan data residency | Isolasi tenant dan lokasi data | Kolom `company_id` disiapkan, fitur belum |
| SOC 24 jam dan SLA | Jaminan operasi penuh | Target internal, bukan SLA |
| Analitik dan BI | Pertanyaan strategis di luar laporan baku | Belum ada ekspor ke gudang data |
| Aplikasi iOS native | Deteksi mock location dan geofence latar | Fase Flutter baru menyasar Android lebih dulu |
| Admin saat offline | HR tidak bisa bekerja tanpa jaringan | Di luar cakupan, admin dianggap selalu online |
| Multi-bahasa penuh | Antarmuka baru siap struktur | Terjemahan Inggris belum diisi |
| Integrasi mesin sidik jari | Perusahaan dengan perangkat lama | Belum ada adaptor perangkat |
| Payroll hukum penuh | PPh 21, BPJS, THR, pesangon | Sengaja di luar cakupan |

Celah di atas tidak harus ditutup untuk portofolio. Yang penting adalah menyebutnya lebih dulu sebelum ditanya.

### 22.3 Urutan menaikkan kelas

Jika nanti ingin naik dari portofolio ke pemakaian nyata, urutannya:

1. Impor massal dan struktur organisasi bertingkat.
2. Delegasi persetujuan dan kalender shift yang lebih fleksibel.
3. Mode kerja lapangan dan kerja dari rumah dengan bukti terpisah.
4. SSO, MFA terpusat, dan audit akses.
5. Pemantauan produksi, backup teruji, dan runbook yang diuji.
6. Kebijakan privasi, DPIA, dan penunjukan penanggung jawab data.
7. Uji penetrasi dan perbaikan temuan.
8. Baru setelah itu integrasi payroll dan pajak dengan praktisi.

Menaikkan kelas bukan soal menambah layar, tetapi menambah jaminan operasi dan kepatuhan.

### 22.4 Cara menyebutkan batas saat presentasi

- "Sistem ini mengurangi peluang titip absen lewat bukti berlapis, bukan menjamin nol."
- "Deteksi mock location penuh baru aktif di aplikasi native, bukan di PWA."
- "Payroll menghitung komponen yang berasal dari absensi; pajak dan BPJS masih manual."
- "Dokumen ini adalah rancangan MVP yang dapat dibangun, bukan spesifikasi enterprise."

Kalimat seperti ini lebih kuat daripada klaim berlebihan, karena menunjukkan pemahaman batas sistem.
