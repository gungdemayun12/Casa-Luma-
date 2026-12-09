# Checklist kesiapan penggunaan perusahaan

Status: **belum selesai**. Dokumen ini bukan sertifikasi kepatuhan atau jaminan bebas bug.

## Payroll
- [ ] Lembur dibayar dari menit aktual yang valid, tidak melebihi approval.
- [ ] Perhitungan nol hari kerja tidak gagal.
- [ ] Prorata dan rate tunjangan konsisten.
- [ ] Nominal slip, rincian, total run dan export direkonsiliasi dengan contoh yang disetujui HR.
- [ ] HR menyetujui kalender kerja, faktor potongan, pengali lembur dan pembulatan.
- [ ] Perusahaan menetapkan perlakuan pajak/BPJS. PRD saat ini menyatakan PPh 21 dan BPJS tidak dihitung otomatis; komponen tersebut diinput manual.
- [ ] Payroll historis yang mungkin terdampak ditinjau; perubahan melalui alur revisi, bukan overwrite diam-diam.

## Akses dan approval
- [ ] Super admin, HR, manager, employee, auditor diuji lewat endpoint dan browser.
- [ ] Data pribadi/rekening/slip dibatasi sesuai kewenangan.
- [ ] Akun istimewa tidak dapat diubah melalui fitur karyawan tanpa kewenangan.
- [ ] Approval sendiri, status terminal dan permintaan bersamaan terlindungi.
- [ ] Menu konsisten dengan permission dan profil employee.

## Operasional
- [ ] Scheduler aktif setelah restart dan memiliki log pemantauan.
- [ ] Backup database/file tersedia dan pemulihan diuji.
- [ ] HTTPS, konfigurasi produksi dan pengelolaan kredensial ditinjau.
- [ ] Penyimpanan serta retensi foto menangani kegagalan.
- [ ] GPS/kamera/QR diuji pada perangkat target.
- [ ] Pengujian MySQL terisolasi mencakup transaksi/konkurensi.
- [ ] Uji penerimaan pengguna oleh HR dan perwakilan masing-masing role selesai.

## Batas aturan payroll
Rumus dalam PRD merupakan aturan aplikasi yang dapat dikonfigurasi, bukan bukti kepatuhan hukum ketenagakerjaan. Sebelum pembayaran nyata, perusahaan perlu memvalidasi aturan tersebut terhadap kontrak kerja dan ketentuan yang berlaku dengan pihak HR/payroll yang berwenang.
