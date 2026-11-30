# CBT SMKS YAPIIM INDRAMAYU

Aplikasi Computer-Based Test berbasis Laravel 12, PHP 8.2+, dan MySQL/MariaDB.

## Persyaratan

- PHP 8.2+ dengan `pdo_sqlite` untuk SQLite atau `pdo_mysql` untuk MySQL/MariaDB
- Composer 2
- SQLite untuk setup lokal sederhana, atau server MySQL/MariaDB
- Node.js dan npm hanya diperlukan jika aset frontend perlu dibangun ulang

## Menjalankan CBT di Windows

### Setup awal

Buka PowerShell di folder proyek. Jika proyek ini sudah berjalan, gunakan `.env` dan database yang ada. Langsung lanjut ke bagian akses laptop atau jaringan.

   ```powershell
   Set-Location 'D:\My Project\CBT'
   composer install
   if (-not (Test-Path .env)) { Copy-Item .env.example .env }
   ```

Untuk setup baru, pilih salah satu database:

- **SQLite:** set `DB_CONNECTION=sqlite` di `.env`, hapus baris `DB_DATABASE` agar Laravel memakai `database/database.sqlite`, lalu buat file bila belum ada: `if (-not (Test-Path database/database.sqlite)) { New-Item -ItemType File database/database.sqlite }`.
- **MySQL/MariaDB:** nyalakan database, misalnya MySQL lewat XAMPP. Buat database kosong dan isi `DB_CONNECTION=mysql`, `DB_HOST=127.0.0.1`, `DB_PORT=3306`, `DB_DATABASE`, `DB_USERNAME`, dan `DB_PASSWORD` sesuai konfigurasi. Tidak perlu menyalakan Apache XAMPP untuk menjalankan Artisan.

Jalankan perintah berikut. Gunakan `key:generate` hanya jika `APP_KEY` masih kosong.

   ```powershell
   php artisan key:generate
   php artisan migrate --seed
   php artisan storage:link
   ```

Jika belum punya akun Admin, buat dengan `php artisan cbt:buat-admin "Nama Admin" admin`. Kata sandi diminta secara tersembunyi.

Jika `public/build/manifest.json` belum ada atau tampilan baru saja diubah, jalankan `npm ci` lalu `npm run build`. Dengan aset hasil build, cukup jalankan server Laravel untuk mengakses CBT dari laptop maupun LAN.

### Akses dari laptop sendiri

Atur `APP_URL=http://127.0.0.1:8000` dalam `.env`, lalu jalankan:

```powershell
php artisan config:clear
php artisan serve --host=127.0.0.1 --port=8000
```

Buka `http://127.0.0.1:8000`. Biarkan terminal berjalan selama CBT digunakan. Tekan **Ctrl+C** untuk menghentikan server.

### Akses dari perangkat lain di jaringan yang sama

1. Hubungkan laptop server dan perangkat lain ke jaringan lokal yang sama.
2. Jalankan `ipconfig` di laptop server. Cari **IPv4 Address** pada adaptor Wi-Fi atau Ethernet yang aktif, misalnya `192.168.1.25`.
3. Ubah `APP_URL` di `.env` ke alamat laptop tersebut, misalnya `http://192.168.1.25:8000`. Set `APP_DEBUG=false` saat aplikasi dibagikan. Hentikan server lama dengan **Ctrl+C**, lalu jalankan:

   ```powershell
   php artisan config:clear
   php artisan serve --host=0.0.0.0 --port=8000
   ```

4. Jika Windows Firewall menampilkan permintaan akses, izinkan PHP pada jaringan **Private** yang Anda percaya. Dari perangkat lain, buka `http://192.168.1.25:8000` dengan IP laptop server yang sebenarnya. Gunakan alamat yang sama pada laptop saat menguji akses LAN.

**Jika tidak bisa dibuka**, coba URL LAN dari laptop server dulu. Jika laptop bisa membuka tetapi perangkat lain tidak, cek Windows Firewall dan pastikan Wi-Fi bukan jaringan tamu yang memblokir komunikasi antarperangkat. Jika port 8000 dipakai aplikasi lain, pilih port lain dan samakan di `APP_URL`, perintah `serve`, serta URL browser.

**Jika halaman tampil tanpa CSS**, hentikan Vite dev server jika masih berjalan, periksa apakah `public/hot` tertinggal, dan gunakan aset hasil `npm run build`. Jika foto atau logo tidak muncul, periksa hasil `php artisan storage:link`.

Server Artisan ini untuk preview dan pengujian lokal. Untuk ujian sungguhan, gunakan server deployment yang sudah diuji.

`SESSION_DRIVER=database` dan `CACHE_STORE=file` sudah disiapkan sesuai kebutuhan deployment.

Setelah login sebagai Admin, dashboard menampilkan ringkasan, pengumuman, dan log aktivitas.
Gunakan sidebar untuk membuka modul master data, impor Excel, pengumuman, pengaturan sistem,
dan identitas sekolah. Modul operasional yang belum dibangun akan ditandai sebagai masih dalam
tahap pengerjaan. Jalankan `php artisan storage:link` agar logo, tanda tangan, dan foto yang
diunggah dapat ditampilkan.

## Deployment cPanel

Panduan staging/production tersedia di [DEPLOYMENT_CPANEL.md](DEPLOYMENT_CPANEL.md). Ringkasnya:

1. Gunakan PHP 8.2+ dan MySQL/MariaDB; pasang Composer dan Node.js sesuai panel hosting.
2. Gunakan dokumen root `public/` di domain atau subdomain aplikasi.
3. Set `APP_ENV=production`, `APP_DEBUG=false`, `APP_URL=https://domain-aplikasi`, dan `APP_KEY` tetap rahasia.
4. Set `SESSION_DRIVER=database`, `CACHE_STORE=file`, serta koneksi database produksi.
5. Jalankan migrasi dan optimasi Laravel, lalu bangun aset dengan `npm run build`.
6. Jalankan `php artisan storage:link` dan pastikan folder `storage/` serta `bootstrap/cache/` dapat ditulis PHP.

## Status implementasi

Fondasi Laravel 12, autentikasi dan portal berbasis peran, serta skema identitas dan master data awal
sudah tersedia. Fitur operasional Admin/Proktor, Guru, dan Siswa dikembangkan bertahap mengikuti PRD.

## AI Question Generator

Di Pengaturan Sistem Admin, pilih provider dan isi kunci yang sesuai di `.env` server. Gunakan `GEMINI_API_KEY`, `OPENAI_API_KEY`, atau `ANTHROPIC_API_KEY`. Model dapat diatur dengan variabel terkait di `.env.example`. Jalankan ulang `php artisan config:cache` jika konfigurasi production sudah di-cache.

Di portal Guru, buka **Daftar Bank Soal → Tambah Soal → Buat Soal (AI)** dari bank milik sendiri. Pilih 5 atau 10 soal dan jumlah opsi sesuai pengaturan bank. Isi capaian pembelajaran dan materi atau topik. Instruksi tambahan dan referensi PDF, DOC, atau DOCX berisi teks bersifat opsional. Periksa draf dan centang soal yang ingin disimpan. Setelah disimpan, soal dapat diedit melalui **View Soal**. Materi dan referensi dikirim ke provider terpilih. Gunakan materi yang boleh dibagikan dan tanpa data pribadi.

## Impor soal dan media

Buka **Daftar Bank Soal → Tambah Soal** dan unduh template Excel 2010 (.xlsx). Isi sheet yang diperlukan. Sheet kosong dilewati. Pada PG, isi kunci dengan satu huruf, misalnya `B`. Pada PG Kompleks, pisahkan huruf dengan `|`, misalnya `A|C`. Untuk bank 4 opsi, kosongkan PilE dan fileE.

Gunakan `file1` dan `file2` untuk media soal, serta `fileA`–`fileE` untuk media opsi PG. Isi nama file beserta ekstensinya. Teks boleh kosong ketika file terkait dicantumkan. Unggah ZIP pada menu yang sama. Letakkan berkas di root ZIP atau folder `media/`. Format yang didukung adalah JPG, JPEG, PNG, WebP, GIF, MP3, WAV, OGG, MP4, dan WebM. Batasnya 200 file, 20 MB per file, dan 50 MB setelah diekstrak. Hosting juga harus mengizinkan ukuran unggahan yang diperlukan melalui konfigurasi PHP.

Gunakan satu tombol **Impor Soal**. Excel wajib dan ZIP opsional. Untuk impor ulang, gunakan **No Soal** dan sheet yang sama di bank tersebut. Soal identik dilewati, soal yang berubah diperbarui jika belum digunakan dalam ujian, dan baris yang tidak tercantum tetap tersimpan. Impor dari workbook lama tanpa nomor tidak memiliki kunci pembaruan.

Berkas ZIP dicocokkan berdasarkan nama dan ekstensi tanpa membedakan huruf besar-kecil di bank yang sama. Nama file yang belum cocok tetap tampil di View Soal. Unggah ulang workbook yang sama bersama ZIP untuk melengkapinya. Jika mengganti isi media, gunakan nama file baru. Untuk menampilkan media, jalankan migrasi terbaru dan pastikan `php artisan storage:link` sudah dijalankan.

## Password dan foto pada kartu peserta

Di **Data Siswa**, unggah foto peserta dan isi **Password Tampil** jika kata sandi perlu tercetak di kartu. Nilainya harus sama dengan kata sandi login. Untuk siswa lama, Admin bisa mengisi kata sandi yang masih diketahui tanpa meresetnya. Setelah diaktifkan, perubahan kata sandi login dari formulir Data Siswa juga memperbarui nilai di kartu. Kartu yang memuat kata sandi diberikan hanya kepada siswa pemiliknya.

Template Excel **Data_Siswa** memiliki kolom opsional `password_tampil` dan `foto`. Untuk foto, tulis nama seperti `siti.png`, lalu unggah ZIP foto bersama Excel. Berkas boleh berada di folder dalam ZIP. Nama yang dirujuk Excel harus unik dalam ZIP, dan file tambahan dilewati. Foto JPG, PNG, dan WebP dibatasi 2 MB per foto dan 30 MB total. Perlakukan workbook berisi kata sandi sebagai dokumen rahasia.

Untuk mengimpor ulang siswa, gunakan `no_peserta` yang sama. Data berubah diperbarui pada akun yang sama dan baris identik dilewati. Kosongkan password atau foto untuk mempertahankan nilai lama. Jika hanya memperbarui siswa, biarkan sheet Data_Guru dan Data_Pelajaran berisi judul kolom saja. Gunakan format teks untuk nomor yang diawali nol.

Excel dan ZIP foto dapat diunggah terpisah. Mengunggah ZIP saja memasang foto pada siswa yang nama filenya sudah tercatat. Foto disimpan di penyimpanan privat agar impor Excel berikutnya bisa menggunakan foto tersebut saat nama file cocok.

## Kosongkan Data

Admin bisa membuka **Pengaturan → Kosongkan Data** untuk memilih beberapa kategori sekaligus. Penghapusan meminta konfirmasi dan kata sandi Admin. Jika memilih Data Siswa, centang opsi penghapusan riwayat untuk turut menghapus pendaftaran ujian, jawaban, dan nilai siswa. Jadwal serta bank soal tetap tersedia. Kategori lain yang masih dibutuhkan oleh data terkait bisa membatalkan seluruh operasi.
