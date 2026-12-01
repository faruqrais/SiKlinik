# Panduan Deployment Vercel, Redis Logging & Pembagian Commit Tim (UAS POPL B)

Dokumen ini menjadi panduan praktis bagi seluruh anggota tim untuk menyelesaikan deployment online, mengaktifkan Redis Logging, menjalankan CI/CD GitHub Actions, serta memastikan setiap anggota tim memiliki bukti commit yang jelas di GitHub.

---

## 1. Panduan Pembagian Commit & Branch GitHub (Wajib per Anggota)

> **Catatan:** Jangan push semua perubahan dalam 1 commit dari 1 akun! Bagi file-file yang sudah dibuat ke dalam branch per anggota agar histori kontribusi di GitHub (`Insights -> Contributors`) terbukti adil dan rapi.

### Pembagian Rekomendasi (3 Anggota Tim)

| Anggota | Branch | Fokus Fitur | File yang Di-commit |
| :--- | :--- | :--- | :--- |
| **Anggota 1** | `feat/uas-queue-monitor` | Nomor Antrean Otomatis, Anti-Bentrok Jadwal & Live Queue Monitor | `database/migrations/2026_12_01_000001_add_queue_fields_to_visits_table.php`, `app/Services/QueueService.php`, `app/Models/Visit.php`, `app/Http/Requests/BookingRequest.php`, `app/Http/Controllers/Patient/BookingController.php`, `app/Http/Controllers/Patient/DashboardController.php`, `app/Http/Controllers/Admin/BookingManagementController.php`, `app/Http/Controllers/QueueMonitorController.php`, `resources/views/queue/monitor.blade.php`, `public/js/queue-monitor.js`, `public/js/booking.js`, `resources/views/patient/booking/*`, `resources/views/admin/bookings/index.blade.php`, `resources/views/welcome.blade.php`, `database/seeders/DatabaseSeeder.php` |
| **Anggota 2** | `feat/uas-redis-logging` | Redis Logging Service, Middleware Activity & Security, Admin Log Viewer | `app/Services/RedisLogService.php`, `app/Logging/*`, `app/Http/Middleware/RequestActivityLogger.php`, `app/Http/Middleware/SecurityHeadersMiddleware.php`, `app/Http/Controllers/Admin/LogViewerController.php`, `app/Http/Controllers/Auth/LoginController.php`, `resources/views/admin/logs/index.blade.php`, `resources/views/layouts/admin.blade.php`, `resources/views/layouts/app.blade.php`, `config/logging.php`, `config/services.php`, `bootstrap/app.php`, `routes/web.php`, `docker-compose.yml` |
| **Anggota 3** | `chore/uas-cicd-vercel` | GitHub Actions CI/CD, Konfigurasi Vercel, Automated Tests, PPT & Dokumentasi | `.github/workflows/ci-cd.yml`, `api/index.php`, `vercel.json`, `.vercelignore`, `app/Providers/AppServiceProvider.php`, `Dockerfile`, `.env.example`, `tests/Feature/*`, `docs/*`, `README.md` |

### Langkah Kerja Git per Anggota
1. Buat branch baru dari `main`:
   ```bash
   git checkout -b feat/uas-queue-monitor
   ```
2. Stage hanya file bagian masing-masing (`git add <file...>`), lalu commit dengan akun Git masing-masing:
   ```bash
   git commit -m "feat: implementasi nomor antrean otomatis, validasi bentrok, dan live queue monitor"
   git push -u origin feat/uas-queue-monitor
   ```
3. Buka **Pull Request (PR)** di GitHub ke branch `main` -> pastikan workflow **GitHub Actions** (`lint` & `build-and-test`) berstatus hijau -> **Merge PR**.

---

## 2. Panduan Deployment ke Vercel + Database Cloud + Upstash Redis

Karena Vercel berjalan secara **serverless** (filesystem read-only selain `/tmp`), gunakan database cloud & Upstash Redis gratis berikut:

### Langkah A: Siapkan Database Cloud Gratis (Pilih Salah Satu)
- **Neon.tech (PostgreSQL)** atau **Aiven / TiDB Cloud (MySQL)** — gratis tanpa kartu kredit.
- Setelah membuat database, catat: `DB_CONNECTION` (`pgsql` atau `mysql`), `DB_HOST`, `DB_PORT`, `DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD`.
- Jalankan migrasi & seeder ke database cloud sekali dari terminal lokal:
  ```bash
  DB_CONNECTION=mysql DB_HOST=<host> DB_PORT=<port> DB_DATABASE=<db> DB_USERNAME=<user> DB_PASSWORD=<pass> php artisan migrate --force --seed
  ```

### Langkah B: Siapkan Upstash Redis (Gratis)
1. Daftar di [upstash.com](https://upstash.com) -> **Create Database** (pilih region terdekat, mis. Singapore).
2. Salin **REST URL** (`UPSTASH_REDIS_REST_URL`) dan **REST Token** (`UPSTASH_REDIS_REST_TOKEN`).

### Langkah C: Deploy di Vercel
1. Login ke [vercel.com](https://vercel.com) -> **Add New Project** -> Import repositori GitHub `SiKlinik`.
2. Pada bagian **Environment Variables**, tambahkan:
   - `APP_KEY`: hasil dari `php artisan key:generate --show`
   - `APP_URL`: `https://<nama-project>.vercel.app`
   - `DB_CONNECTION`, `DB_HOST`, `DB_PORT`, `DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD`
   - `UPSTASH_REDIS_REST_URL`: URL REST dari Upstash
   - `UPSTASH_REDIS_REST_TOKEN`: Token REST dari Upstash
3. Klik **Deploy**! Vercel otomatis memakai `vercel.json` dan `api/index.php`.

### Langkah D (Opsional): Aktifkan Auto-Deploy dari GitHub Actions
Tambahkan 3 secrets berikut di **GitHub Repo -> Settings -> Secrets and variables -> Actions**:
- `VERCEL_TOKEN` (dari Vercel Account Settings -> Tokens)
- `VERCEL_ORG_ID` & `VERCEL_PROJECT_ID` (dari `.vercel/project.json` setelah menjalankan `vercel link`)

---

## 3. Menjalankan Redis Logging Secara Lokal (Docker Compose)

Jika ingin menguji koneksi **Redis TCP** secara lokal sebelum deploy:
```bash
docker compose up -d redis
```
Pastikan `.env` memiliki `REDIS_HOST=127.0.0.1` dan `REDIS_PORT=6379`, lalu jalankan:
```bash
php artisan migrate --seed
php artisan serve
```
Buka `http://127.0.0.1:8000/admin/logs` (login admin: `admin@siklinik.com` / `admin123`) -> badge akan berubah menjadi **Connected: Redis Server (TCP RESP)**.

---

## 4. Checklist Screenshot untuk Melengkapi PPT UAS

Buka [Presentasi_UAS_POPL_B_SiKlinik.pptx](Presentasi_UAS_POPL_B_SiKlinik.pptx) dan isi nama anggota serta tempelkan screenshot berikut pada kotak placeholder yang sudah disiapkan:
1. **Slide 1**: Isi Nama, NIM, dan username GitHub anggota tim.
2. **Slide 3**: Screenshot `/queue-monitor` dan halaman Struk Booking / validasi slot bentrok.
3. **Slide 4**: Screenshot tab **GitHub Actions** dengan status `lint` & `build-and-test` hijau.
4. **Slide 5**: Isi URL Vercel asli + screenshot dashboard Vercel (`Ready`) & halaman aplikasi live.
5. **Slide 6**: Screenshot `/admin/logs` yang menampilkan badge **Connected: Upstash Redis** dan 3 simulasi debugging.
6. **Slide 8**: Screenshot halaman GitHub **Insights -> Contributors** / daftar commit anggota tim.
