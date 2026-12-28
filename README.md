# Wedding Planner

Aplikasi web untuk membantu calon pengantin merencanakan pernikahan dalam satu tempat: tugas, jadwal, anggaran, vendor, tamu, hingga susunan acara. Dikembangkan sebagai proyek magang di WIT.ID.

## Tentang Aplikasi

Persiapan pernikahan melibatkan banyak hal yang saling berkaitan: apa yang harus dikerjakan, berapa biayanya, vendor mana yang dipakai, siapa saja yang hadir, dan bagaimana susunan acaranya. Wedding Planner menghimpunnya dalam satu proyek wedding yang berisi data kedua mempelai, tanggal, venue, dan seluruh modul perencanaan.

## Peran Pengguna

| Peran | Akses |
| --- | --- |
| **Owner** | Membuat proyek, mengelola seluruh data, mengundang atau mencabut undangan Member, serta membatalkan, memulihkan, atau menghapus proyek |
| **Member** | Bergabung memakai kode undangan untuk melihat perkembangan proyek tanpa mengubah datanya, dan dapat keluar dari proyek |
| **Tamu** | Tidak perlu akun. Mengisi RSVP melalui tautan undangan setelah verifikasi nomor telepon |

## Alur Penggunaan

1. Owner mendaftar atau login, lalu membuat proyek wedding dan mengisi onboarding (nama mempelai, tanggal mulai dan selesai, venue, alamat, kota, perkiraan jumlah tamu).
2. Owner menyusun checklist, anggaran, vendor, appointment, dan acara.
3. Owner dapat mengundang Member lewat email akun yang sudah terdaftar. Kode undangan berlaku 30 menit (default).
4. Owner membagikan tautan undangan tamu, lalu memantau RSVP.
5. Dashboard merangkum seluruh perkembangan sampai hari pernikahan.

Status proyek mengikuti tanggal pernikahan (**Planning**, **In Progress**, **Completed**), atau **Cancelled** bila dibatalkan. Proyek hanya bisa dihapus setelah dibatalkan, dan Member tidak dapat mengaksesnya selama berstatus Cancelled.

## Fitur

### Dashboard
Informasi pernikahan dan hitung mundur, progres task, ringkasan anggaran, kegiatan mendatang, serta rekap RSVP tamu.

### Checklist dan Task
Task dikelompokkan dalam checklist (maksimal 50 task per checklist), dengan progres penyelesaian dan hapus massal.

### Budget dan Expense
- Anggaran per kategori, termasuk kategori buatan sendiri
- Pencatatan pengeluaran dan pembayaran dalam Rupiah
- Ringkasan sisa anggaran, penanda melebihi anggaran, dan progres pembayaran

### Vendor
- Data vendor dengan kategori, prioritas, dan status booking
- Vendor dengan harga kesepakatan wajib ditautkan ke anggaran, dan pengeluarannya tercatat otomatis
- Perlindungan data keuangan saat vendor dibatalkan atau dihapus

### Appointment
Jadwal pertemuan yang dapat dikaitkan dengan vendor, dengan opsi berulang (harian, mingguan, bulanan, maksimal 30 kali) dan preferensi pengingat. Pengiriman notifikasi pengingat belum tersedia.

### Event dan Rundown
- Acara berstatus Draft, Scheduled, Completed, atau Cancelled
- Penjadwalan ulang, pembatalan, serta pemulihan acara yang dihapus
- Susunan kegiatan (rundown) per acara dengan waktu dan deskripsi

### Guest dan RSVP
- Satu tautan undangan per proyek, yang dapat dibuat ulang
- Tamu menyatakan hadir atau tidak hadir beserta jumlah orang (maksimal 5), dan dapat mengubahnya satu kali
- Pengaturan batas waktu RSVP, jumlah orang per tamu, dan kapasitas acara
- Owner dapat mengoreksi, menghapus, memulihkan, dan mengekspor daftar tamu (CSV atau PDF)

### Akun
Login email atau Google, penautan dan pelepasan akun Google, verifikasi email, foto profil, pengaturan tampilan, serta penonaktifan dan penghapusan akun.

## Teknologi

| Bagian | Teknologi |
| --- | --- |
| Backend | Laravel 13, Fortify, Socialite |
| Frontend | React 19, Inertia.js 3, TypeScript, Tailwind CSS 4 |
| Build | Vite 8, Wayfinder |
| Database | MySQL 8.4 |
| Testing | Pest, PHPStan (Larastan), Pint |

## Menjalankan di Lokal

### Prasyarat

- PHP 8.4.1 atau lebih baru (CI memakai PHP 8.5)
- Composer
- Node.js 22 dan npm
- MySQL 8.4

Aplikasi menggunakan fitur khusus MySQL, sehingga SQLite dan PostgreSQL tidak didukung.

### Instalasi

1. Clone repository:

   ```bash
   git clone https://github.com/NaovalOcta/wedding-planner.git
   cd wedding-planner
   ```

2. Buat database kosong:

   ```sql
   CREATE DATABASE wedding_planner;
   ```

3. Salin file environment, lalu sesuaikan nilai `DB_*`:

   ```bash
   cp .env.example .env
   ```

4. Jalankan setup (install dependency, membuat app key, migrasi, dan build frontend):

   ```bash
   composer setup
   php artisan storage:link
   ```

5. Jalankan aplikasi:

   ```bash
   composer dev
   ```

   Buka `http://localhost:8000`.

6. Untuk proses terjadwal (status acara, penghapusan tamu dan akun), jalankan di terminal terpisah:

   ```bash
   php artisan schedule:work
   ```

## Konfigurasi Layanan Eksternal

| Layanan | Variabel | Keterangan |
| --- | --- | --- |
| Login Google | `GOOGLE_CLIENT_ID`, `GOOGLE_CLIENT_SECRET`, `GOOGLE_REDIRECT_URI` | Redirect URI lokal: `http://localhost:8000/auth/google/callback` |
| Email | `MAIL_*`, `BREVO_MAIL_*` | Default `MAIL_MAILER=log`, email hanya ditulis ke log |
| OTP RSVP (WhatsApp) | `GUEST_RSVP_TRANSPORT=meta`, `GUEST_RSVP_META_*` | Nonaktif secara default, sehingga OTP tidak terkirim |

Jangan pernah commit file `.env`.

## Pemeriksaan Kode

```bash
npm run check          # lint dan format frontend
npm run types:check    # pemeriksaan tipe TypeScript
composer lint:check    # format PHP
composer types:check   # analisis statis PHP
php artisan test       # test otomatis
```

Test otomatis memerlukan database MySQL terpisah khusus testing beserta variabel `BVFI_TEST_*`. Tanpa itu test akan ditolak, sebagai perlindungan agar database development tidak terhapus.

## Continuous Integration

GitHub Actions berjalan pada setiap pull request dan push ke `main`. CI memverifikasi setup aplikasi dengan MySQL serta smoke test halaman utama. Test otomatis, format, dan analisis tipe belum diperiksa di CI.

## Keterbatasan yang Diketahui

- Fitur notifikasi dan pembaruan tampilan dashboard belum masuk ke `main`.
- Masih ada technical debt, di antaranya format kode yang belum konsisten.
- Aplikasi belum di-hosting.
