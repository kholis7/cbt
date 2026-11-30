# Deployment cPanel

Panduan ini untuk staging atau produksi CBT Laravel 12 pada shared hosting cPanel.

## 1. Persyaratan

- PHP 8.2 atau lebih baru.
- Ekstensi PHP: `pdo_mysql`, `mbstring`, `openssl`, `fileinfo`, `gd` atau `imagick`, dan `zip`.
- MySQL atau MariaDB dengan akun database terpisah.
- Composer dan Node.js tersedia pada Terminal cPanel atau dibangun di mesin lokal.
- SSL/TLS aktif pada domain atau subdomain.

## 2. Struktur berkas

Unggah seluruh proyek di luar `public_html` bila hosting memungkinkan. Jika proyek terletak di
`~/cbt/`, arahkan domain/subdomain ke `~/cbt/public`.

Jangan menjadikan folder root Laravel sebagai document root. Arahkan document root ke folder `public/`.

Untuk subfolder:

```text
https://domain.sch.id/cbt
```

deployment subfolder memerlukan aturan redirect/alias yang aman dan umumnya lebih sulit; deployment
sebagai subdomain atau domain sendiri lebih direkomendasikan.

## 3. Konfigurasi lingkungan

Salin `.env.example` menjadi `.env`, lalu set minimal:

```dotenv
APP_ENV=production
APP_DEBUG=false
APP_URL=https://domain-atau-subdomain-aplikasi
APP_KEY=nilai-kunci-panjang-yang-aman

DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=nama_database
DB_USERNAME=username_database
DB_PASSWORD=password_database

SESSION_DRIVER=database
CACHE_STORE=file
FILESYSTEM_DISK=local
```

Bangun `APP_KEY` sekali di lingkungan produksi dengan `php artisan key:generate --show`, simpan
hasilnya, dan jangan ubah kunci setelah data login berisi sesi aktif.

Jangan mengunggah `.env`, folder `.git`, `node_modules/`, atau file backup database ke folder publik.

## 4. Migrasi dan aset

Di Terminal cPanel pada root proyek:

```bash
composer install --no-dev --optimize-autoloader
php artisan key:generate --force
php artisan migrate --force
php artisan storage:link
php artisan config:cache
php artisan route:cache
php artisan view:cache
php artisan optimize
npm ci
npm run build
```

Urutan `npm ci` dan `npm run build` dapat dilakukan sebelum deploy; hasil `public/build/` harus
tersedia di produksi. Jika Node.js tidak tersedia di cPanel, bangun aset di mesin lokal lalu
unggah folder `public/build/`.

Buat administrator pertama:

```bash
php artisan cbt:buat-admin "Nama Admin" username-admin
```

## 5. Hak akses

Pastikan proses PHP dapat menulis:

- `storage/`
- `bootstrap/cache/`
- `public/storage/` sebagai tautan simbolik atau junction

Gunakan hak akses yang konsisten; jangan memakai `777`. Biasanya `755` untuk folder dan `644`
untuk berkas sudah cukup. Sesuaikan sesuai kebijakan cPanel.

## 6. Pengecekan sebelum uji siswa

1. Buka halaman login melalui HTTPS; pastikan tidak ada pencampuran HTTP/HTTPS.
2. Login sebagai Admin dan buat satu akun siswa uji.
3. Unggah logo dan tanda tangan, lalu pastikan kedua gambar dimuat.
4. Pastikan daftar hadir, kartu peserta, berita acara, dan daftar nilai dapat dibuka serta dicetak.
5. Buat jadwal, token, bank soal enam tipe, dan satu sesi uji.
6. Uji mulai, autosave, kehilangan fokus, pengumpulan, koreksi esai, dan ekspor CSV/XLSX.
7. Coba dari ponsel dan laptop yang berada pada jaringan berbeda.
8. Aktifkan backup database dan folder `storage/app/public/`.

## 7. Target uji

- Buka/masuk halaman ujian dan autosave: p95 maksimal 2 detik pada target kapasitas.
- Pengumpulan: p95 maksimal 5 detik.
- Kegagalan HTTP atau CSRF: 0% pada jalur uji.
- Uji minimum 60 peserta bersamaan memakai akun sintetis atau sesi staging.
- Jangan memulai uji beban nyata terhadap jadwal yang dipakai untuk nilai siswa.

## 8. Pemecahan masalah

- **419 Page Expired**: pastikan HTTPS konsisten, `APP_URL` benar, cookie sesi dapat disetel, dan
  `APP_KEY` tidak berubah. Hapus `bootstrap/cache/config.php` jika konfigurasi lama tertinggal.
- **500 pada file gambar**: jalankan `php artisan storage:link`; periksa izin dan apakah
  `public/storage` mengarah ke `storage/app/public`.
- **404 asset build**: jalankan `npm run build` atau unggah `public/build/`.
- **Error database**: cek kredensial, host, port, ekstensi `pdo_mysql`, dan izin akun database.
- **Halaman lambat**: aktifkan OPcache bila tersedia; cek Redis/database session dan kapasitas RAM
  sebelum menambah PHP workers.
