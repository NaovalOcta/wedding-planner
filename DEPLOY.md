# Deploy ke Vercel

Branch `deploy/vercel` adalah versi yang di-hosting. `main` tetap versi utama: perbaikan aplikasi dikerjakan di sana, lalu `main` di-merge ke branch ini.

| Kebutuhan | Layanan |
| --- | --- |
| Aplikasi | Vercel, runtime container (`Dockerfile.vercel`: Ubuntu, Apache, PHP 8.5) |
| Database | TiDB Cloud (MySQL compatible) |
| Foto profil | Supabase Storage lewat S3 |
| Tugas berkala | cron-job.org memanggil `/cron/run` |
| Email | SMTP Brevo |

## Variabel

Daftarnya ada di `.env.vercel.example`. Isi di dashboard Vercel, jangan di-commit.

## Database

Migrasi dijalankan dari komputer sendiri ke database TiDB yang kosong, bukan saat container menyala.

## Tugas berkala

Di cron-job.org, buat satu job `GET https://<domain>/cron/run` setiap 5 menit dengan header `Authorization: Bearer <CRON_SECRET>`. Tanpa token yang benar, alamat itu menjawab 404.

## Keterbatasan

- OTP RSVP tamu lewat WhatsApp belum aktif tanpa kredensial Meta.
- Runtime container Vercel masih beta.
