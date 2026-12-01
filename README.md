# SiKlinik — Sistem Informasi Manajemen Klinik, Live Queue & Redis Logging

Repositori ini menggunakan struktur **terpisah antara `frontend/` dan `backend/`**:

- **`backend/`**: Aplikasi **Laravel 12** (REST API `/api/v1/*`, Admin Panel, Antrean Otomatis, Live Queue Monitor, Redis Logging, PDF Struk, & PHPUnit Tests).
- **`frontend/`**: Aplikasi **Vite** mandiri (Live Queue Monitor, Direktori Dokter & Tarif, Login Pasien, & Booking Online) yang berkomunikasi ke backend melalui environment variable `VITE_API_BASE_URL`.

---

## Konfigurasi Environment (Lokal & Deployment Terpisah)

### 1. Backend (`backend/.env.example`)
Saat deploy **backend** (Vercel / Railway), atur environment variable berikut:
```env
APP_URL=https://siklinik-backend.vercel.app
FRONTEND_URL=https://siklinik-frontend.vercel.app
UPSTASH_REDIS_REST_URL=https://...upstash.io
UPSTASH_REDIS_REST_TOKEN=...
```
> `FRONTEND_URL` mengizinkan CORS dari domain frontend (bisa diisi lebih dari satu dipisahkan koma).

### 2. Frontend (`frontend/.env.example`)
Saat deploy **frontend** (Vercel / Netlify, set **Root Directory** = `frontend`), atur environment variable berikut:
```env
VITE_API_BASE_URL=https://siklinik-backend.vercel.app/api/v1
VITE_BACKEND_URL=https://siklinik-backend.vercel.app
```

---

## Menjalankan Secara Lokal

### Terminal 1 — Jalankan Backend (`http://127.0.0.1:8000`)
```bash
cd backend
cp .env.example .env
composer install
php artisan key:generate
php artisan migrate --seed
php artisan serve
```

### Terminal 2 — Jalankan Frontend (`http://127.0.0.1:5173`)
```bash
cd frontend
cp .env.example .env
npm install
npm run dev
```

---

## Endpoint API Backend (`/api/v1`)
- `GET /api/v1/health` — Cek koneksi frontend ke backend
- `GET /api/v1/queue-monitor` — Data antrean real-time (PII-masked)
- `GET /api/v1/complaints` — Daftar keluhan
- `GET /api/v1/doctors` — Daftar dokter, jadwal & tarif
- `GET /api/v1/booking/slots` — Cek slot jam terisi
- `POST /api/v1/auth/login` — Login pasien (Bearer Token)
- `POST /api/v1/bookings` — Buat booking + nomor antrean otomatis
- `GET /api/v1/bookings/history` — Riwayat booking pasien

---

## CI/CD & Pengujian
Workflow [.github/workflows/ci-cd.yml](.github/workflows/ci-cd.yml) menjalankan:
1. **Lint (`backend/`)**: `php -l` & `php vendor/bin/pint --test`
2. **Build & Test**: Build Vite `backend/` & `frontend/`, lalu jalankan `php artisan test`
3. **Deploy**: Deploy production ke Vercel pada branch `main`
