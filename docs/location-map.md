# Peta lokasi kerja

Dialog tambah/ubah menggunakan Leaflet dengan tile standar OpenStreetMap. Tidak ada prefetch, unduhan massal, atau penyimpanan tile offline. Atribusi tetap terlihat. Peta memuat tile eksternal saat dialog dibuka; koordinat dikirim ke Nominatim hanya melalui tombol GPS atau Cari alamat, bukan saat mengetik atau menggeser penanda.

GPS memerlukan HTTPS atau localhost dan izin browser. Akurasi perangkat bukan jaminan ketepatan titik. Nama lokasi, radius, dan metode tetap diatur manual. Alamat hasil Nominatim dibatasi 255 karakter sesuai kolom form, lalu dapat dikoreksi sebelum disimpan.

## Operasional

Endpoint `GET /locations/reverse-geocode` memakai autentikasi, middleware sesi yang sama dengan halaman lokasi, izin `org.manage`, validasi koordinat, dan throttle per pengguna. Upstream tetap `https://nominatim.openstreetmap.org/reverse`, tanpa URL dari pengguna. User-Agent mengidentifikasi Hadir dan `APP_URL`; atur APP_URL ke URL deployment yang valid.

Cache menyimpan alamat tujuh hari. Lock global dan timestamp bersama membatasi upstream menjadi maksimal satu permintaan per 1,1 detik, tanpa retry otomatis. Semua instance deployment HARUS menggunakan cache bersama (database atau Redis) dengan prefix yang sama. Jangan gunakan array/null di produksi atau file cache terpisah pada beberapa server. Permintaan yang bersamaan mendapat 429 dan dapat dicoba lagi manual. Kebijakan: https://operations.osmfoundation.org/policies/nominatim/ dan https://operations.osmfoundation.org/policies/tiles/ . Untuk trafik besar gunakan layanan geocoding tersendiri sesuai kebijakan penyedia.

## Pengujian

`php artisan test --compact --filter=LocationAddressTest` memakai HTTP palsu dan guard SQLite `:memory:` serta menolak cached config sebelum RefreshDatabase berjalan. Tidak ada panggilan Nominatim atau perubahan basis data operasional dalam pengujian ini.
