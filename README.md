# SINTESIS

Sistem Informasi Intern Inosoft Trans Sistem. Aplikasi web untuk mengelola peserta magang, mulai dari lowongan, seleksi, presensi berbasis lokasi, izin, tugas, logbook, evaluasi, sampai sertifikat.

Dibangun dengan Laravel 12, Vue 3, Inertia.js 2, Tailwind CSS 4, dan MySQL.

## Kebutuhan

- PHP 8.2 beserta Composer
- Node.js beserta npm
- MySQL

## Pemasangan

1. Buka terminal di folder proyek ini, lalu pasang library.

   ```bash
   composer install
   npm install
   ```

2. Salin berkas konfigurasi dan buat kunci aplikasi.

   ```bash
   cp .env.example .env
   php artisan key:generate
   ```

3. Buat basis data MySQL bernama `sintesis_web`, lalu atur `.env`.

   ```env
   DB_CONNECTION=mysql
   DB_HOST=127.0.0.1
   DB_PORT=3306
   DB_DATABASE=sintesis_web
   DB_USERNAME=
   DB_PASSWORD=
   ```

4. Isi basis data dengan salah satu cara berikut.

   - Impor berkas `sintesis_web.sql`, atau
   - jalankan `php artisan migrate --seed` untuk tabel baru beserta data contoh.

5. Hubungkan penyimpanan publik, bangun antarmuka, dan jalankan aplikasi.

   ```bash
   php artisan storage:link
   npm run build
   php artisan serve
   ```

Untuk pengembangan, gunakan `composer dev` agar server dan Vite berjalan bersamaan.

## Pengaturan presensi

Nilai berikut bersifat opsional di `.env`. Jika tidak diisi, nilai bawaan dari `config/attendance.php` digunakan.

| Variabel | Nilai bawaan | Kegunaan |
|---|---|---|
| `OFFICE_LATITUDE` | -7.3172337 | Garis lintang kantor |
| `OFFICE_LONGITUDE` | 112.7888917 | Garis bujur kantor |
| `ATTENDANCE_MAX_RADIUS` | 100 | Radius presensi WFO dalam meter |
| `WORK_START_TIME` | 09:00 | Jam masuk |
| `WORK_END_TIME` | 16:00 | Jam pulang |
| `LATE_TOLERANCE_MINUTES` | 0 | Toleransi keterlambatan |

## Penggunaan

| Peran | Halaman masuk | Kegiatan utama |
|---|---|---|
| Kandidat | `/login` atau `/register` | Melihat lowongan, mengirim lamaran, memantau status |
| Peserta magang | `/login` | Presensi, izin, tugas, logbook, analitik, sertifikat, testimoni |
| Mentor | `/internal/login` | Tugas, persetujuan izin, tinjauan logbook, pemantauan absensi, evaluasi |
| Admin | `/internal/login` | Lowongan, rekrutmen, pengguna, data magang, pemantauan, jejak audit |

Kandidat otomatis menjadi peserta magang setelah admin menerima lamaran dan menetapkan mentor.

## Penyimpanan berkas

- Foto profil dan foto presensi berada di `storage/app/public`.
- CV, surat pengantar, dan kartu identitas pelamar bersifat privat, berada di `storage/app/private`, dan hanya dapat dibuka admin.

## Pengujian

Pengujian memakai basis data MySQL terpisah bernama `sintesis_phpunit`. Buat basis data kosong tersebut lebih dahulu, lalu jalankan:

```bash
php vendor/bin/phpunit tests/Feature/Sintesis
```

## Saat membagikan proyek

Jangan sertakan `.env` karena berisi kredensial dan `storage/app/private` karena berisi berkas pribadi pelamar. Folder `vendor` dan `node_modules` juga tidak perlu disertakan karena dapat dipasang ulang.
