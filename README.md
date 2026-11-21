# 🎟️ TiketEvent — Aplikasi Tiket Event + Midtrans Sandbox

Final project individu bootcamp **Fullstack Developer** dengan **Laravel (REST API)** dan **React.js (SPA)**.
Dokumen ini adalah **modul mengajar langkah demi langkah**, mulai dari instalasi sampai presentasi, untuk ±11 pertemuan × 3 jam.

![Halaman Home](docs/screenshots/home.png)

> **Cara membaca modul ini**
>
> - Materi setiap pertemuan ada di folder `docs/modul/`, **satu file per pertemuan**. Buka dari [Daftar Isi](#daftar-isi).
> - Setiap pertemuan (P1–P11) berisi: **Tujuan**, **Langkah**, kode lengkap, **💡 Penjelasan**, **🧑‍🏫 Catatan Mengajar**, dan **✅ Checkpoint**.
> - Blok kode diberi judul nama file, contoh 📄 `backend/app/Models/Event.php`. Ketik/salin persis ke file tersebut.
> - Proyek jadi sudah tersedia di folder `backend/` dan `frontend/`. Gunakan sebagai kunci jawaban atau untuk demo.

---

## Daftar Isi

**Pengantar** (di file ini):

- [1. Gambaran Proyek](#1-gambaran-proyek)
- [2. Menjalankan Proyek Jadi (Quick Start)](#2-menjalankan-proyek-jadi-quick-start)
- [3. Persiapan Alat & Akun](#3-persiapan-alat--akun)
- [4. Rencana 11 Pertemuan](#4-rencana-11-pertemuan)

**Modul per pertemuan** (folder [`docs/modul/`](docs/modul/), satu file per pertemuan):

| Pertemuan | Modul |
|---|---|
| P1 | [ERD, Migration, Seeder](docs/modul/P01-erd-migration-seeder.md) |
| P2 | [Auth, Role, CRUD API Event & Jenis Tiket](docs/modul/P02-auth-role-crud-api.md) |
| P3 | [React: Setup, Layout, Auth, Daftar & Detail Event](docs/modul/P03-react-daftar-detail-event.md) |
| P4 | [Halaman Admin: CRUD Event & Jenis Tiket](docs/modul/P04-halaman-admin.md) |
| P5 | [Checkout + Penguncian Kuota](docs/modul/P05-checkout-penguncian-kuota.md) |
| P6 | [Snap Token + Popup Pembayaran](docs/modul/P06-snap-popup-pembayaran.md) |
| P7 | [Webhook, ngrok, Penerbitan Tiket & Email](docs/modul/P07-webhook-ngrok-tiket-email.md) |
| P8 | [Tiket Saya + QR, Expire Otomatis](docs/modul/P08-tiket-saya-qr-expire.md) |
| P9 | [Scanner Check-in, Transaksi & Dashboard](docs/modul/P09-scanner-transaksi-dashboard.md) |
| P10 | [Pengujian, Bug Fix & Deploy](docs/modul/P10-pengujian-bugfix-deploy.md) |
| P10 (lanjutan) | [Panduan Deploy ke VPS DigitalOcean](docs/modul/P10b-deploy-vps.md) |
| P10 (lanjutan) | [Panduan Deploy ke VPS Sumopod](docs/modul/P10c-deploy-sumopod.md) |
| P11 | [Presentasi](docs/modul/P11-presentasi.md) |
| — | [Lampiran](docs/modul/lampiran.md) |

---

## 1. Gambaran Proyek

Aplikasi penjualan tiket event. Customer membeli tiket dan membayar lewat **Midtrans Snap (Sandbox)**. Setelah lunas,
tiket ber-**QR code** terbit dan dikirim lewat email. Di pintu masuk, admin men-**scan QR** untuk check-in.

### Fitur per peran

| Peran | Fitur |
|---|---|
| **Publik** | Lihat daftar event, cari event, lihat detail event & jenis tiket |
| **Customer** | Daftar/masuk, pilih tiket, bayar via Midtrans, lihat status pembayaran, riwayat order, "Tiket Saya" + QR |
| **Admin** | Dashboard ringkas, kelola event (upload banner), kelola jenis tiket, lihat transaksi, scan QR check-in |

### Teknologi

| Bagian | Teknologi |
|---|---|
| Backend | Laravel 13 (REST API), Laravel Sanctum (token), MySQL 8 |
| Pembayaran | Midtrans Snap (Sandbox), package `midtrans/midtrans-php` |
| Email | Mailtrap Sandbox, Mailable Markdown, Queue driver `database` |
| Frontend | React 19 + Vite, React Router, axios, Tailwind CSS v4, lucide-react (ikon) |
| QR | `react-qr-code` (menampilkan QR), `html5-qrcode` (scanner kamera) |

### Arsitektur

```mermaid
flowchart LR
    U([Browser]) -->|SPA| R[React + Vite<br/>localhost:5173]
    R -->|axios + Bearer token| L[Laravel API<br/>localhost:8000/api]
    L --> DB[(MySQL)]
    L -->|Snap token| M[Midtrans Sandbox]
    R -->|window.snap.pay| M
    M -->|Webhook notifikasi<br/>lewat ngrok| L
    L -->|Queue| Q[queue:work] -->|SMTP| E[Mailtrap]
```

### Alur pembayaran (inti proyek)

```mermaid
sequenceDiagram
    actor C as Customer
    participant R as React
    participant L as Laravel API
    participant D as MySQL
    participant M as Midtrans

    C->>R: Pilih tiket, klik "Bayar Sekarang"
    R->>L: POST /api/checkout
    L->>D: lockForUpdate ticket_types, cek sisa kuota,<br/>buat order "pending", sold += qty
    L->>M: Minta Snap token (order_id, gross_amount, item_details, expiry)
    M-->>L: snap_token
    L-->>R: data order + snap_token
    R->>M: window.snap.pay(snap_token)
    C->>M: Bayar (VA / QRIS / kartu)
    M->>L: POST /api/midtrans/notification (webhook)
    L->>L: Verifikasi signature_key + cek idempoten
    L->>D: order "paid", buat baris tickets, log payments
    L-->>M: 200 OK
    R->>L: GET /api/orders/{code} (polling tiap 5 detik)
    L-->>R: status "paid" → tampilkan tiket
```

> **Prinsip penting:** callback `onSuccess` di React **bukan** sumber kebenaran. Status pembayaran hanya diubah oleh
> **webhook** yang signature-nya valid. React cukup menanyakan status ke backend (polling).

### Struktur folder akhir

```text
final-project-ticketing-system-laravel-reactjs/
├── backend/                     # Laravel 13 (REST API)
│   ├── app/
│   │   ├── Console/Commands/    # orders:expire, midtrans:simulate, user:password
│   │   ├── Http/
│   │   │   ├── Controllers/     # Auth, Event, Checkout, Order, MyTicket, MidtransNotification
│   │   │   │   └── Admin/       # Event, TicketType, Order, Checkin, Stats
│   │   │   ├── Middleware/      # RoleMiddleware
│   │   │   ├── Requests/        # Form Request (validasi)
│   │   │   └── Resources/       # API Resource (format JSON)
│   │   ├── Mail/                # PaymentSuccessMail, OrderExpiredMail
│   │   ├── Models/              # User, Event, TicketType, Order, OrderItem, Ticket, Payment
│   │   └── Services/            # OrderService, MidtransService
│   ├── config/midtrans.php
│   ├── database/migrations, seeders
│   ├── lang/id/validation.php
│   ├── resources/views/mail/    # template email (Markdown)
│   └── routes/api.php, console.php
├── deploy/                      # konfigurasi VPS (panduan deploy): nginx.conf, supervisor.conf, cron, deploy.sh
├── frontend/                    # React + Vite + Tailwind
│   ├── e2e/                     # smoke test Playwright (helpers.js, smoke.spec.js)
│   ├── playwright.config.js
│   └── src/
│       ├── components/          # Navbar, EventCard, StatusBadge, ProtectedRoute, ...
│       ├── context/             # AuthContext
│       ├── layouts/             # MainLayout, AdminLayout
│       ├── lib/                 # api.js (axios), format.js, midtrans.js
│       └── pages/               # Home, EventDetail, Login, Register, customer/*, admin/*
└── docs/
    ├── tiket-event.postman_collection.json
    └── screenshots/
```

---

## 2. Menjalankan Proyek Jadi (Quick Start)

Untuk demo di kelas atau mengecek kunci jawaban.

```bash
# 1. Backend
cd backend
composer install
cp .env.example .env            # Windows CMD: copy .env.example .env
php artisan key:generate
# -> buat database "tiket_event" di MySQL, lalu isi MIDTRANS_* dan MAIL_* di .env
php artisan migrate --seed
php artisan storage:link
php artisan serve               # http://localhost:8000

# 2. Terminal kedua (masih di folder backend): pengirim email
php artisan queue:work

# 3. Terminal ketiga (masih di folder backend): expire otomatis
php artisan schedule:work

# 4. Terminal keempat (dari folder root proyek): frontend
cd frontend
npm install
cp .env.example .env            # isi VITE_MIDTRANS_CLIENT_KEY
npm run dev                     # http://localhost:5173

# 5. Terminal kelima (dari folder manapun): redirect notification midtrans to localhost:8000 (laravel)
ngrok http 8000
```

Akun demo hasil seeder (password semua: `password`):

| Peran | Email |
|---|---|
| Admin | `admin@tiket.test` |
| Customer | `budi@tiket.test` |

> Tanpa ngrok pun alur pembayaran bisa diuji dengan simulator webhook bawaan proyek:
> `php artisan midtrans:simulate INV-XXXXXXXX-XXXXXX settlement` (lihat [P8](docs/modul/P08-tiket-saya-qr-expire.md)).

Untuk menguji semua skenario sekaligus di browser, jalankan smoke test Playwright dari folder `frontend`:
`npm run test:e2e` (lihat [P10](docs/modul/P10-pengujian-bugfix-deploy.md)).

---

## 3. Persiapan Alat & Akun

Pastikan sebelum P1 semua siswa sudah memasang alat berikut.

| Alat | Versi minimal | Cek dengan |
|---|---|---|
| PHP | 8.4 (`composer.lock` berisi paket Symfony 8 yang butuh PHP 8.4+) | `php -v` |
| Composer | 2.x | `composer -V` |
| MySQL | 8.x (Laragon/XAMPP) | `mysql --version` |
| Node.js | 22.x LTS ke atas (proyek dibuat dengan Node 24) | `node -v` |
| Git | terbaru | `git --version` |
| Postman | terbaru | — |
| Google Chrome | terbaru (dipakai smoke test Playwright di P10) | — |
| ngrok | terbaru | `ngrok version` |

Ekstensi PHP yang wajib aktif: `pdo_mysql`, `mbstring`, `openssl`, `curl`, `fileinfo`, `gd` (cek dengan `php -m`).
Di **Laragon** semuanya sudah aktif. Cukup klik **Start All** agar MySQL berjalan.

Akun yang perlu dibuat (gratis):

1. **Midtrans** → <https://dashboard.midtrans.com/register>. Setelah masuk, pastikan mode **Sandbox** aktif,
   lalu buka **Settings → Access Keys** untuk melihat *Merchant ID*, *Client Key*, dan *Server Key*.
2. **Mailtrap** → <https://mailtrap.io>. Buka **Email Testing → Inboxes → My Inbox → SMTP Settings** untuk
   melihat *username* & *password* SMTP.
3. **ngrok** → <https://dashboard.ngrok.com/signup>. Salin *authtoken* dari dashboard.

Ekstensi VS Code yang membantu: *PHP Intelephense*, *Laravel Blade Snippets*, *ES7+ React snippets*,
*Tailwind CSS IntelliSense*, *Prettier*.

> 🔐 **Aturan keamanan key** (sampaikan sejak awal):
> - **Server Key** hanya boleh ada di `.env` backend. Siapa pun yang memegang Server Key bisa memalsukan transaksi.
> - **Client Key** boleh ada di frontend (memang dipakai di browser).
> - File `.env` **tidak boleh di-commit**. Yang di-commit adalah `.env.example` dengan nilai kosong.
> - Setiap siswa memakai akun Sandbox masing-masing.

---

## 4. Rencana 11 Pertemuan

| Pertemuan | Topik | Hasil akhir |
|---|---|---|
| [**P1**](docs/modul/P01-erd-migration-seeder.md) | ERD, migration, seeder | Database 7 tabel + data contoh |
| [**P2**](docs/modul/P02-auth-role-crud-api.md) | Auth + role, CRUD API event & jenis tiket | API teruji di Postman |
| [**P3**](docs/modul/P03-react-daftar-detail-event.md) | React: setup, layout, auth, daftar & detail event | Home, Detail Event, Login, Register |
| [**P4**](docs/modul/P04-halaman-admin.md) | Halaman admin (CRUD event & tiket) | Admin bisa kelola event, banner, jenis tiket |
| [**P5**](docs/modul/P05-checkout-penguncian-kuota.md) | Checkout + penguncian kuota | `POST /api/checkout` aman dari overselling |
| [**P6**](docs/modul/P06-snap-popup-pembayaran.md) | Snap token + popup pembayaran | Popup Midtrans muncul, halaman status & riwayat |
| [**P7**](docs/modul/P07-webhook-ngrok-tiket-email.md) | Webhook + ngrok + pembuatan tiket + email | Order otomatis lunas, tiket terbit, email terkirim |
| [**P8**](docs/modul/P08-tiket-saya-qr-expire.md) | Tiket Saya + QR, expire otomatis | QR tiket tampil, order basi dibatalkan otomatis |
| [**P9**](docs/modul/P09-scanner-transaksi-dashboard.md) | Scanner check-in + dashboard + transaksi | Admin scan QR, dashboard ringkas |
| [**P10**](docs/modul/P10-pengujian-bugfix-deploy.md) | Bug fix + deploy | Aplikasi online |
| [**P11**](docs/modul/P11-presentasi.md) | Presentasi | Demo end-to-end |

Pembagian waktu umum setiap pertemuan (3 jam): **20 menit** review & konsep → **2 jam** live coding bersama →
**30 menit** latihan mandiri/debugging → **10 menit** checkpoint & tugas rumah.
