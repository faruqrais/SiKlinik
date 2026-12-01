# SiKlinik Backend — API & Sistem Informasi Manajemen Klinik

Repositori ini merupakan **Backend Laravel 12** untuk **SiKlinik** (melanjutkan pengembangan dari UTS hingga UAS Praktikum POPL B).
Untuk **Frontend terpisah (Vite)**, berada pada folder/repositori `siklinik-frontend` yang berkomunikasi dengan backend ini melalui `/api/v1/*`.

---

## Fitur Utama (UTS -> UAS)

- **Admin Panel & Patient Portal**: Autentikasi & RBAC (`admin`/`patient`), CRUD Dokter (dengan kategori spesialisasi & tarif dinamis), Pasien, Rekam Medis Kunjungan, serta Booking & Struk PDF.
- **Nomor Antrean Otomatis & Validasi Jadwal**: Nomor antrean harian (`A-001`, ...), validasi jadwal praktek dokter, dan anti-bentrok slot.
- **Live Queue Monitor (`/queue-monitor`)**: Monitor antrean real-time dengan auto-refresh 5 detik & masking PII.
- **Redis Logging (`/admin/logs`)**: Custom Monolog channel `redis` (`Upstash REST` / `Redis TCP`) + simulasi 3 kasus debugging.
- **REST API (`/api/v1/*`) & CORS**: Siap diakses oleh repo Frontend terpisah.

---

## Konfigurasi Environment Deployment (`.env`)

Saat deploy Backend ke **Vercel** (`vercel.json` + `api/index.php`), atur Environment Variables berikut:
```env
APP_URL=https://siklinik-backend.vercel.app
FRONTEND_URL=https://siklinik-frontend.vercel.app
UPSTASH_REDIS_REST_URL=https://...upstash.io
UPSTASH_REDIS_REST_TOKEN=...
```
> `FRONTEND_URL` digunakan oleh `config/cors.php` agar domain Frontend diizinkan mengakses `/api/v1/*`.

---

## Endpoint API (`/api/v1`)
- `GET /api/v1/health` — Cek status koneksi backend
- `GET /api/v1/queue-monitor` — Data antrean real-time (PII-masked)
- `GET /api/v1/complaints` — Daftar keluhan
- `GET /api/v1/doctors` — Daftar dokter, jadwal & tarif
- `GET /api/v1/booking/slots` — Cek slot jam terisi
- `POST /api/v1/auth/login` — Login pasien (Bearer Token)
- `POST /api/v1/bookings` — Buat booking + nomor antrean otomatis
- `GET /api/v1/bookings/history` — Riwayat booking pasien

---

## Menjalankan Lokal & Testing
```bash
cp .env.example .env
composer install
php artisan key:generate
php artisan migrate --seed
php artisan test
php artisan serve
```
