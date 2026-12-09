# Kontribusi

1. Baca `PRD-SISTEM-ABSENSI.md` bagian 7 sebelum mengubah aturan absensi dan bagian 5/14 sebelum mengubah akses.
2. Gunakan branch `feat/<topik>`, `fix/<topik>`, atau `docs/<topik>`. Commit memakai awalan `feat:`, `fix:`, `test:`, `docs:`, atau `chore:` dengan uraian singkat.
3. Simpan perhitungan domain di Actions/Services, bukan React atau controller. Semua waktu absolut disimpan UTC; tanggal kerja mengikuti zona perusahaan.
4. Setiap perubahan perilaku memerlukan tes, termasuk penolakan akses, validasi, dan kasus batas. Jangan melemahkan kontrol agar tes lama lulus.
5. Jalankan `composer test`, `composer lint`, `npm run lint`, `npm run typecheck`, `npm run format:check`, dan `npm run build` sebelum PR.
6. Jangan commit `.env`, data pribadi, token, selfie, log, atau cadangan. Seeder hanya data fiktif.
7. PR menjelaskan alasan, berkas terkait, hasil tes, perubahan migrasi, dan batas yang belum diuji. Minta tinjauan sebelum merge; branch protection harus diaktifkan oleh pemilik repositori.
8. Jangan menandai checklist selesai hanya karena kode ada. Pengujian ponsel nyata, beban, backup/restore, dan produksi memerlukan bukti terpisah.

Pada Laragon apabila Composer tidak ada di PATH, gunakan `php C:/laragon/bin/composer/composer.phar` sebagai pengganti perintah `composer`.
