# SiKlinik — Sistem Informasi Manajemen Klinik, Live Queue & Redis Logging

Aplikasi Sistem Informasi Manajemen Klinik berbasis **Laravel 12** dengan Patient Portal, Manajemen Dokter & Rekam Medis, **Nomor Antrean Otomatis + Validasi Anti-Bentrok Jadwal**, **Live Queue Monitor Real-Time**, **Redis Logging**, **CI/CD GitHub Actions**, dan **Deployment Vercel Serverless**.

Proyek ini merupakan pengembangan lanjutan dari **UTS** menuju produk final **UAS Praktikum POPL B**.

---

## Fitur Utama (UTS -> UAS)

### Fitur UTS (Selesai & Disempurnakan)
- **Autentikasi & RBAC**: Login, Registrasi, proteksi middleware `role:admin` dan `role:patient`, logout CSRF-protected (`POST /logout`).
- **Admin Panel**: Dashboard statistik & pendapatan, CRUD Dokter, CRUD Pasien, CRUD Rekam Medis Kunjungan, serta manajemen status booking & konfirmasi pembayaran.
- **Patient Portal**: Dashboard pasien, Edit Profil, Riwayat Medis, Wizard Booking Online 4 langkah, Pembatalan Booking, serta Cetak/Download Struk PDF (`barryvdh/laravel-dompdf`).

### Fitur Lanjutan UAS (Baru)
1. **Sistem Nomor Antrean Otomatis & Validasi Slot Bentrok** (`App\Services\QueueService`):
   - Pembuatan nomor antrean harian otomatis (`A-001`, `A-002`, ...) secara transaksional (`lockForUpdate`).
   - Nomor antrean tampil di riwayat booking, halaman struk, PDF struk, dan panel admin.
   - Validasi bentrok jadwal dokter di backend (`BookingRequest`) dan pengecekan slot terisi secara real-time di frontend (`/patient/booking/slots`).
2. **Live Queue Monitor Real-Time** (`/queue-monitor` & `/queue-monitor/data`):
   - Layar monitor ruang tunggu dengan auto-refresh JSON setiap 5 detik.
   - Tombol **Panggil / Panggil Ulang** pada panel admin untuk menyorot nomor antrean ke layar monitor.
   - Perlindungan privasi (PII masking) pada tampilan publik (nama pasien disamarkan, NIK tidak pernah ditampilkan).
3. **Redis Logging & Admin Log Viewer** (`/admin/logs`):
   - Channel Monolog kustom `redis` (`App\Logging\CreateRedisLogger` + `App\Services\RedisLogService`).
   - Mendukung **Upstash Redis REST API** (untuk Vercel Serverless) maupun **Redis TCP** (untuk lokal/Docker) dengan mekanisme fallback aman.
   - Middleware `RequestActivityLogger` mencatat aktivitas mutasi data, slow request (>500ms), dan error 4xx/5xx, disertai penyensoran otomatis field sensitif (`password`, `nik`, `_token`).
   - Halaman **Admin Redis Log Viewer** dengan filter level, pencarian, dan **Simulasi 3 Kasus Debugging** siap demo.

---

## CI/CD (GitHub Actions)

Workflow berada pada [.github/workflows/ci-cd.yml](.github/workflows/ci-cd.yml) dengan 3 tahapan:
1. **Lint**: Cek sintaks PHP (`php -l`) dan standar gaya kode menggunakan **Laravel Pint** (`php vendor/bin/pint --test`).
2. **Build & Test**: Install dependensi Composer & NPM, build frontend Vite (`npm run build`), jalankan **PHPUnit Feature & Unit Tests** (`php artisan test`), serta verifikasi migrasi dan registrasi route.
3. **Deploy to Vercel**: Otomatis mem-build dan deploy ke Vercel Production saat push ke branch `main` (jika secrets Vercel sudah dikonfigurasi).

---

## Panduan Menjalankan Lokal

```bash
# 1. Install dependensi
composer install
npm install

# 2. Konfigurasi environment
cp .env.example .env
php artisan key:generate

# 3. (Opsional) Jalankan Redis lokal via Docker untuk Redis Logging TCP
docker compose up -d redis

# 4. Migrasi & seeding data demo (termasuk antrean hari ini A-001 & A-002)
php artisan migrate --seed

# 5. Jalankan aplikasi & test
php artisan test
php artisan serve
```

### Akun Demo Default (Seeder)
- **Admin**: `admin@siklinik.com` / `admin123`
- **Pasien 1**: `andi@email.com` / `pasien123`
- **Pasien 2**: `susi@email.com` / `pasien123`

---

## Deployment Vercel & Presentasi UAS

- **Konfigurasi Vercel**: `api/index.php`, `vercel.json`, `.vercelignore`
- **Panduan Lengkap Deploy Vercel, Upstash Redis & Pembagian Commit Tim**: [docs/UAS_DEPLOYMENT_AND_COMMIT_GUIDE.md](docs/UAS_DEPLOYMENT_AND_COMMIT_GUIDE.md)
- **Slide Presentasi UAS**: [docs/Presentasi_UAS_POPL_B_SiKlinik.pptx](docs/Presentasi_UAS_POPL_B_SiKlinik.pptx)
- **Docker Hub (Rilis UTS)**: `raisulakram/siklinik:v1-UTS`
