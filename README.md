# 🎟️ TiketEvent — Aplikasi Tiket Event + Midtrans Sandbox

Final project individu bootcamp **Fullstack Developer** dengan **Laravel (REST API)** dan **React.js (SPA)**.
Dokumen ini adalah **modul mengajar langkah demi langkah**, mulai dari instalasi sampai presentasi, untuk ±11 pertemuan × 3 jam.

![Halaman Home](docs/screenshots/home.png)

> **Cara membaca modul ini**
>
> - Setiap pertemuan (P1–P11) berisi: **Tujuan**, **Langkah**, kode lengkap, **💡 Penjelasan**, **🧑‍🏫 Catatan Mengajar**, dan **✅ Checkpoint**.
> - Blok kode diberi judul nama file, contoh 📄 `backend/app/Models/Event.php`. Ketik/salin persis ke file tersebut.
> - Proyek jadi sudah tersedia di folder `backend/` dan `frontend/`. Gunakan sebagai kunci jawaban atau untuk demo.

---

## Daftar Isi

1. [Gambaran Proyek](#1-gambaran-proyek)
2. [Menjalankan Proyek Jadi (Quick Start)](#2-menjalankan-proyek-jadi-quick-start)
3. [Persiapan Alat & Akun](#3-persiapan-alat--akun)
4. [Rencana 11 Pertemuan](#4-rencana-11-pertemuan)
5. [P1 — ERD, Migration, Seeder](#p1--erd-migration-seeder)
6. [P2 — Auth, Role, CRUD API Event & Jenis Tiket](#p2--auth-role-crud-api-event--jenis-tiket)
7. [P3 — React: Setup, Layout, Auth, Daftar & Detail Event](#p3--react-setup-layout-auth-daftar--detail-event)
8. [P4 — Halaman Admin: CRUD Event & Jenis Tiket](#p4--halaman-admin-crud-event--jenis-tiket)
9. [P5 — Checkout + Penguncian Kuota](#p5--checkout--penguncian-kuota)
10. [P6 — Snap Token + Popup Pembayaran](#p6--snap-token--popup-pembayaran)
11. [P7 — Webhook, ngrok, Penerbitan Tiket & Email](#p7--webhook-ngrok-penerbitan-tiket--email)
12. [P8 — Tiket Saya + QR, Expire Otomatis](#p8--tiket-saya--qr-expire-otomatis)
13. [P9 — Scanner Check-in, Transaksi & Dashboard](#p9--scanner-check-in-transaksi--dashboard)
14. [P10 — Pengujian, Bug Fix & Deploy](#p10--pengujian-bug-fix--deploy)
15. [P11 — Presentasi](#p11--presentasi)
16. [Lampiran](#lampiran)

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
├── deploy/                      # konfigurasi VPS (P10): nginx.conf, supervisor.conf, cron, deploy.sh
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
```

Akun demo hasil seeder (password semua: `password`):

| Peran | Email |
|---|---|
| Admin | `admin@tiket.test` |
| Customer | `budi@tiket.test` |

> Tanpa ngrok pun alur pembayaran bisa diuji dengan simulator webhook bawaan proyek:
> `php artisan midtrans:simulate INV-XXXXXXXX-XXXXXX settlement` (lihat [P8](#p8--tiket-saya--qr-expire-otomatis)).

Untuk menguji semua skenario sekaligus di browser, jalankan smoke test Playwright dari folder `frontend`:
`npm run test:e2e` (lihat [P10](#p10--pengujian-bug-fix--deploy)).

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
| **P1** | ERD, migration, seeder | Database 7 tabel + data contoh |
| **P2** | Auth + role, CRUD API event & jenis tiket | API teruji di Postman |
| **P3** | React: setup, layout, auth, daftar & detail event | Home, Detail Event, Login, Register |
| **P4** | Halaman admin (CRUD event & tiket) | Admin bisa kelola event, banner, jenis tiket |
| **P5** | Checkout + penguncian kuota | `POST /api/checkout` aman dari overselling |
| **P6** | Snap token + popup pembayaran | Popup Midtrans muncul, halaman status & riwayat |
| **P7** | Webhook + ngrok + pembuatan tiket + email | Order otomatis lunas, tiket terbit, email terkirim |
| **P8** | Tiket Saya + QR, expire otomatis | QR tiket tampil, order basi dibatalkan otomatis |
| **P9** | Scanner check-in + dashboard + transaksi | Admin scan QR, dashboard ringkas |
| **P10** | Bug fix + deploy | Aplikasi online |
| **P11** | Presentasi | Demo end-to-end |

Pembagian waktu umum setiap pertemuan (3 jam): **20 menit** review & konsep → **2 jam** live coding bersama →
**30 menit** latihan mandiri/debugging → **10 menit** checkpoint & tugas rumah.

---

## P1 — ERD, Migration, Seeder

**Tujuan:** membuat proyek Laravel, merancang database 7 tabel, dan mengisi data contoh.

### 1.1 Membuat proyek Laravel

Buka terminal di folder proyek, lalu:

```bash
composer create-project laravel/laravel backend
cd backend
```

💡 **Penjelasan:** perintah ini mengunduh kerangka Laravel terbaru (Laravel 13) ke folder `backend`. Secara default
Laravel memakai SQLite, jadi pesan *"could not find driver"* di akhir instalasi bisa diabaikan. Kita akan mengganti ke MySQL.

### 1.2 Database & file `.env`

Buat database kosong bernama `tiket_event` (lewat HeidiSQL/phpMyAdmin di Laragon, atau terminal):

```bash
mysql -uroot -e "CREATE DATABASE tiket_event CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;"
```

Ubah bagian berikut di 📄 `backend/.env`:

```env
APP_NAME="Tiket Event"
APP_URL=http://localhost:8000
FRONTEND_URL=http://localhost:5173

APP_LOCALE=id
APP_FAKER_LOCALE=id_ID

DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=tiket_event
DB_USERNAME=root
DB_PASSWORD=

QUEUE_CONNECTION=database
```

> Di `.env` bawaan Laravel 13, `DB_CONNECTION` masih `sqlite` dan baris `DB_HOST` sampai `DB_PASSWORD` masih diawali
> tanda `#` (komentar). Hapus tanda `#` dan ubah nilainya seperti di atas. `FRONTEND_URL` belum ada, jadi tambahkan
> sendiri di bawah `APP_URL`.

Lakukan perubahan yang sama di `.env.example`, tetapi **tanpa** nilai rahasia.

Lalu di 📄 `backend/config/app.php`, ubah timezone dan tambahkan `frontend_url` di bawah `url`:

```php
    'url' => env('APP_URL', 'http://localhost'),

    // Alamat aplikasi React, dipakai untuk link di email
    'frontend_url' => env('FRONTEND_URL', 'http://localhost:5173'),

    // ...

    'timezone' => 'Asia/Jakarta',
```

💡 **Penjelasan:**
- `APP_URL` harus sama dengan alamat `php artisan serve` (`http://localhost:8000`), karena URL gambar banner dibentuk dari nilai ini.
- `timezone` Asia/Jakarta membuat jam yang disimpan sesuai WIB. API mengirim tanggal dalam format ISO UTC
  (`2026-10-28T12:00:00Z`), lalu browser menampilkannya kembali sesuai zona waktu pengguna.

### 1.3 Pasang Sanctum (API token)

```bash
php artisan install:api
```

Jawab **yes** saat ditanya apakah ingin menjalankan migration. Di akhir proses muncul pesan
`Please add the [Laravel\Sanctum\HasApiTokens] trait to your User model`. Itu dikerjakan di langkah 1.5:
model `User` yang kita salin sudah memakai `HasApiTokens`.

💡 **Penjelasan:** `install:api` memasang **Laravel Sanctum**, membuat file `routes/api.php` (semua route di dalamnya
otomatis berawalan `/api`), dan membuat tabel `personal_access_tokens` untuk menyimpan token login.

### 1.4 ERD

```mermaid
erDiagram
    users ||--o{ orders : membuat
    events ||--o{ ticket_types : memiliki
    orders ||--|{ order_items : berisi
    ticket_types ||--o{ order_items : dipesan
    order_items ||--o{ tickets : menerbitkan
    orders ||--o{ payments : "log webhook"

    users {
        bigint id PK
        string name
        string email UK
        string password
        enum role "admin | customer"
    }
    events {
        bigint id PK
        string title
        string slug UK
        text description
        string venue
        datetime start_at
        string banner "nullable"
        enum status "draft | published"
    }
    ticket_types {
        bigint id PK
        bigint event_id FK
        string name
        int price
        int quota
        int sold
    }
    orders {
        bigint id PK
        bigint user_id FK
        string order_code UK
        int total
        enum status "pending | paid | expired | failed"
        string snap_token "nullable"
        datetime expires_at
        datetime paid_at "nullable"
    }
    order_items {
        bigint id PK
        bigint order_id FK
        bigint ticket_type_id FK
        int qty
        int price
    }
    tickets {
        bigint id PK
        bigint order_item_id FK
        string code UK
        datetime checked_in_at "nullable"
    }
    payments {
        bigint id PK
        bigint order_id FK
        string transaction_id
        string payment_type
        string transaction_status
        json raw_response
    }
```

💡 **Penjelasan desain:**
- **`ticket_types.sold`** menyimpan jumlah tiket yang sudah dipesan (pending + paid). Sisa kuota = `quota - sold`.
  Kuota langsung "ditahan" saat checkout, dan dikembalikan jika order kedaluwarsa atau gagal.
- **`order_items.price`** menyalin harga saat checkout. Jika admin mengubah harga nanti, riwayat order tetap benar.
- **`tickets`** dibuat **satu baris per orang**. Membeli 3 tiket berarti ada 3 QR code berbeda.
- **`payments`** adalah log setiap notifikasi Midtrans, berguna untuk audit dan debugging.
- Harga disimpan sebagai **integer Rupiah** (tanpa desimal) agar tidak ada masalah pembulatan.

### 1.5 Model & migration

Buat model beserta migration. **Urutan penting**: tabel yang direferensikan (foreign key) harus dibuat lebih dulu.

```bash
php artisan make:model Event -m
php artisan make:model TicketType -m
php artisan make:model Order -m
php artisan make:model OrderItem -m
php artisan make:model Ticket -m
php artisan make:model Payment -m
```

> ⚠️ Jalankan satu per satu. Jika dua migration dibuat pada detik yang sama, urutannya bisa tertukar
> (`order_items` sebelum `orders`) dan migrate akan gagal karena foreign key.

Tambahkan kolom `role` di migration users bawaan, 📄 `backend/database/migrations/0001_01_01_000000_create_users_table.php`:

```php
        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('email')->unique();
            $table->timestamp('email_verified_at')->nullable();
            $table->string('password');
            $table->enum('role', ['admin', 'customer'])->default('customer');
            $table->rememberToken();
            $table->timestamps();
        });
```

Isi file migration lain (nama file Anda akan berbeda tanggalnya):

📄 `backend/database/migrations/xxxx_xx_xx_xxxxxx_create_events_table.php`

```php
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('events', function (Blueprint $table) {
            $table->id();
            $table->string('title');
            $table->string('slug')->unique(); // dipakai di URL: /events/konser-musik-2026
            $table->text('description');
            $table->string('venue');
            $table->dateTime('start_at');
            $table->string('banner')->nullable(); // path gambar di storage/app/public
            // draft = belum tampil ke publik, published = tampil di halaman Home
            $table->enum('status', ['draft', 'published'])->default('draft');
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('events');
    }
};
```

📄 `backend/database/migrations/xxxx_xx_xx_xxxxxx_create_ticket_types_table.php`

```php
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('ticket_types', function (Blueprint $table) {
            $table->id();
            $table->foreignId('event_id')->constrained()->cascadeOnDelete();
            $table->string('name'); // contoh: Reguler, VIP, Early Bird
            $table->unsignedInteger('price'); // Rupiah tanpa desimal
            $table->unsignedInteger('quota'); // total tiket yang tersedia
            $table->unsignedInteger('sold')->default(0); // tiket yang sudah dipesan (pending + paid)
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('ticket_types');
    }
};
```

📄 `backend/database/migrations/xxxx_xx_xx_xxxxxx_create_orders_table.php`

```php
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('orders', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('order_code')->unique(); // dikirim ke Midtrans sebagai order_id
            $table->unsignedInteger('total');
            $table->enum('status', ['pending', 'paid', 'expired', 'failed'])->default('pending');
            $table->string('snap_token')->nullable();
            $table->dateTime('expires_at');
            $table->dateTime('paid_at')->nullable();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('orders');
    }
};
```

📄 `backend/database/migrations/xxxx_xx_xx_xxxxxx_create_order_items_table.php`

```php
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('order_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained()->cascadeOnDelete();
            $table->foreignId('ticket_type_id')->constrained()->restrictOnDelete();
            $table->unsignedInteger('qty');
            // harga disalin saat checkout, supaya riwayat order tidak berubah
            // walaupun admin mengubah harga tiket di kemudian hari
            $table->unsignedInteger('price');
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('order_items');
    }
};
```

📄 `backend/database/migrations/xxxx_xx_xx_xxxxxx_create_tickets_table.php`

```php
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('tickets', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_item_id')->constrained()->cascadeOnDelete();
            $table->string('code')->unique(); // isi QR code
            $table->dateTime('checked_in_at')->nullable(); // null = belum masuk venue
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('tickets');
    }
};
```

📄 `backend/database/migrations/xxxx_xx_xx_xxxxxx_create_payments_table.php`

```php
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        // Log setiap notifikasi (webhook) dari Midtrans
        Schema::create('payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained()->cascadeOnDelete();
            $table->string('transaction_id')->nullable();
            $table->string('payment_type')->nullable(); // bank_transfer, gopay, qris, dll.
            $table->string('transaction_status'); // settlement, pending, expire, dll.
            $table->json('raw_response'); // seluruh isi notifikasi, berguna untuk debugging
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('payments');
    }
};
```

💡 **Penjelasan:**
- `foreignId('event_id')->constrained()` membuat kolom + foreign key ke tabel `events`.
- `cascadeOnDelete()` artinya jika event dihapus, jenis tiketnya ikut terhapus.
- `restrictOnDelete()` pada `order_items.ticket_type_id` **mencegah** jenis tiket yang pernah dibeli dihapus,
  sehingga riwayat transaksi tidak rusak.
- `unique()` pada `slug`, `order_code`, dan `tickets.code` menjamin tidak ada duplikat di level database.

Sekarang isi model. Laravel 13 memakai **atribut PHP** `#[Fillable([...])]`, yang setara dengan
`protected $fillable = [...]` di versi Laravel sebelumnya.

📄 `backend/app/Models/User.php`

```php
<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;

#[Fillable(['name', 'email', 'password', 'role'])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasApiTokens, HasFactory, Notifiable;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
        ];
    }

    public function orders(): HasMany
    {
        return $this->hasMany(Order::class);
    }

    public function isAdmin(): bool
    {
        return $this->role === 'admin';
    }
}
```

📄 `backend/app/Models/Event.php`

```php
<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

#[Fillable(['title', 'slug', 'description', 'venue', 'start_at', 'banner', 'status'])]
class Event extends Model
{
    protected function casts(): array
    {
        return [
            'start_at' => 'datetime',
        ];
    }

    public function ticketTypes(): HasMany
    {
        return $this->hasMany(TicketType::class);
    }

    // Scope: Event::published()->get() hanya mengambil event yang sudah tayang
    public function scopePublished(Builder $query): void
    {
        $query->where('status', 'published');
    }

    // URL lengkap banner. Seeder memakai URL gambar dari internet,
    // sedangkan upload admin disimpan di storage/app/public/banners.
    public function bannerUrl(): ?string
    {
        if (! $this->banner) {
            return null;
        }

        if (Str::startsWith($this->banner, 'http')) {
            return $this->banner;
        }

        return Storage::disk('public')->url($this->banner);
    }
}
```

📄 `backend/app/Models/TicketType.php`

```php
<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['event_id', 'name', 'price', 'quota', 'sold'])]
class TicketType extends Model
{
    // Nilai default saat membuat data baru
    protected $attributes = [
        'sold' => 0,
    ];

    // Data dari form berupa string ("150000"), cast agar selalu jadi angka
    protected function casts(): array
    {
        return [
            'event_id' => 'integer',
            'price' => 'integer',
            'quota' => 'integer',
            'sold' => 'integer',
        ];
    }

    public function event(): BelongsTo
    {
        return $this->belongsTo(Event::class);
    }

    public function orderItems(): HasMany
    {
        return $this->hasMany(OrderItem::class);
    }

    // Sisa tiket yang masih bisa dibeli
    public function remaining(): int
    {
        return max(0, $this->quota - $this->sold);
    }
}
```

📄 `backend/app/Models/Order.php`

```php
<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;

#[Fillable(['user_id', 'order_code', 'total', 'status', 'snap_token', 'expires_at', 'paid_at'])]
class Order extends Model
{
    protected function casts(): array
    {
        return [
            'expires_at' => 'datetime',
            'paid_at' => 'datetime',
        ];
    }

    // Route model binding memakai order_code: GET /api/orders/INV-XXXX
    public function getRouteKeyName(): string
    {
        return 'order_code';
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function items(): HasMany
    {
        return $this->hasMany(OrderItem::class);
    }

    // Order -> OrderItem -> Ticket
    public function tickets(): HasManyThrough
    {
        return $this->hasManyThrough(Ticket::class, OrderItem::class);
    }

    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class);
    }

    // Kembalikan kuota tiket ketika order batal / kedaluwarsa
    public function releaseQuota(): void
    {
        foreach ($this->items as $item) {
            TicketType::whereKey($item->ticket_type_id)->decrement('sold', $item->qty);
        }
    }
}
```

📄 `backend/app/Models/OrderItem.php`

```php
<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['order_id', 'ticket_type_id', 'qty', 'price'])]
class OrderItem extends Model
{
    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function ticketType(): BelongsTo
    {
        return $this->belongsTo(TicketType::class);
    }

    public function tickets(): HasMany
    {
        return $this->hasMany(Ticket::class);
    }

    public function subtotal(): int
    {
        return $this->price * $this->qty;
    }
}
```

📄 `backend/app/Models/Ticket.php`

```php
<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['order_item_id', 'code', 'checked_in_at'])]
class Ticket extends Model
{
    protected function casts(): array
    {
        return [
            'checked_in_at' => 'datetime',
        ];
    }

    public function orderItem(): BelongsTo
    {
        return $this->belongsTo(OrderItem::class);
    }
}
```

📄 `backend/app/Models/Payment.php`

```php
<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['order_id', 'transaction_id', 'payment_type', 'transaction_status', 'raw_response'])]
class Payment extends Model
{
    protected function casts(): array
    {
        return [
            'raw_response' => 'array',
        ];
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }
}
```

💡 **Penjelasan:**
- **Relasi**: `hasMany` (satu ke banyak), `belongsTo` (milik satu). Contoh: `$event->ticketTypes` dan `$ticketType->event`.
- **`casts()`** mengubah tipe data otomatis: `start_at` menjadi objek Carbon (tanggal), `raw_response` (JSON) menjadi array PHP,
  dan `password` di-hash otomatis saat disimpan.
- **`scopePublished`** membuat query siap pakai: `Event::published()->get()`.
- **`getRouteKeyName()`** pada `Order` membuat URL `/api/orders/INV-...` mencari berdasarkan `order_code`, bukan `id`.
  Kode order lebih aman ditampilkan daripada id berurutan (1, 2, 3...).
- **`releaseQuota()`** mengembalikan kuota. Method ini dipakai nanti di P6–P8.
- `HasApiTokens` di model `User` memberi method `createToken()` milik Sanctum.

### 1.6 Seeder

📄 `backend/database/seeders/DatabaseSeeder.php`

```php
<?php

namespace Database\Seeders;

use App\Models\Event;
use App\Models\User;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        // Akun untuk login saat demo (password: password)
        User::create([
            'name' => 'Admin Tiket',
            'email' => 'admin@tiket.test',
            'password' => 'password', // otomatis di-hash oleh cast 'hashed'
            'role' => 'admin',
        ]);

        User::create([
            'name' => 'Budi Customer',
            'email' => 'budi@tiket.test',
            'password' => 'password',
            'role' => 'customer',
        ]);

        $events = [
            [
                'title' => 'Jakarta Music Festival 2026',
                'venue' => 'JIExpo Kemayoran, Jakarta',
                'days' => 30,
                'status' => 'published',
                'description' => "Festival musik tahunan dengan lebih dari 20 musisi lokal dan internasional.\nNikmati 2 panggung, food court, dan area komunitas.",
                'tickets' => [
                    ['name' => 'Early Bird', 'price' => 150000, 'quota' => 50],
                    ['name' => 'Reguler', 'price' => 250000, 'quota' => 200],
                    ['name' => 'VIP', 'price' => 750000, 'quota' => 30],
                ],
            ],
            [
                'title' => 'Tech Conference Indonesia',
                'venue' => 'ICE BSD, Tangerang',
                'days' => 45,
                'status' => 'published',
                'description' => "Konferensi teknologi untuk developer, product manager, dan startup founder.\nMateri: AI, cloud, dan web modern.",
                'tickets' => [
                    ['name' => 'Student', 'price' => 100000, 'quota' => 100],
                    ['name' => 'Professional', 'price' => 350000, 'quota' => 150],
                ],
            ],
            [
                'title' => 'Stand Up Comedy Night',
                'venue' => 'Teater Salihara, Jakarta',
                'days' => 14,
                'status' => 'published',
                'description' => 'Malam penuh tawa bersama komika-komika terbaik tanah air.',
                'tickets' => [
                    ['name' => 'Reguler', 'price' => 120000, 'quota' => 100],
                    ['name' => 'Front Row', 'price' => 200000, 'quota' => 5],
                ],
            ],
            [
                'title' => 'Workshop UI/UX Design',
                'venue' => 'Co-working Space Dago, Bandung',
                'days' => 21,
                'status' => 'published',
                'description' => 'Workshop praktik merancang aplikasi dari riset pengguna sampai prototipe di Figma.',
                'tickets' => [
                    ['name' => 'Peserta', 'price' => 75000, 'quota' => 40],
                ],
            ],
            [
                'title' => 'Pameran Seni Rupa Nusantara',
                'venue' => 'Galeri Nasional, Jakarta',
                'days' => 60,
                'status' => 'draft', // belum tampil di halaman publik
                'description' => 'Pameran karya seni rupa dari 34 provinsi.',
                'tickets' => [
                    ['name' => 'Umum', 'price' => 50000, 'quota' => 300],
                ],
            ],
        ];

        foreach ($events as $data) {
            $slug = Str::slug($data['title']);

            $event = Event::create([
                'title' => $data['title'],
                'slug' => $slug,
                'description' => $data['description'],
                'venue' => $data['venue'],
                'start_at' => now()->addDays($data['days'])->setTime(19, 0),
                'banner' => "https://picsum.photos/seed/{$slug}/1200/600",
                'status' => $data['status'],
            ]);

            // createMany: membuat banyak ticket_types sekaligus lewat relasi
            $event->ticketTypes()->createMany($data['tickets']);
        }
    }
}
```

Jalankan:

```bash
php artisan migrate:fresh --seed
```

💡 **Penjelasan:** `migrate:fresh` menghapus semua tabel lalu menjalankan ulang semua migration. `--seed` menjalankan
`DatabaseSeeder`. Banner seeder memakai gambar dari `picsum.photos` agar tampilan langsung menarik.
Event "Pameran Seni Rupa" sengaja berstatus **draft** untuk mendemonstrasikan event yang tidak tampil di publik.
Tiket "Front Row" sengaja diberi kuota 5 untuk demo tiket habis.

### 🧑‍🏫 Catatan Mengajar P1

- Mulai dengan menggambar ERD di papan tulis **bersama siswa**. Tanyakan: "Kenapa harga perlu disalin ke `order_items`?",
  "Kenapa tiket dibuat per orang, bukan per order?"
- Tunjukkan hasil tabel di HeidiSQL/phpMyAdmin setelah migrate.
- Demo Tinker untuk mencoba relasi:
  ```bash
  php artisan tinker
  >>> App\Models\Event::first()->ticketTypes
  >>> App\Models\TicketType::first()->event->title
  ```
- Kesalahan umum: lupa menyalakan MySQL (`SQLSTATE[HY000] [2002]`), urutan migration tertukar, typo nama kolom di `#[Fillable]`.

### ✅ Checkpoint P1

- [ ] `php artisan migrate:fresh --seed` berjalan tanpa error
- [ ] Ada 7 tabel utama + data 2 user, 5 event, 9 jenis tiket
- [ ] Relasi bisa dicoba di Tinker

---

## P2 — Auth, Role, CRUD API Event & Jenis Tiket

**Tujuan:** membuat API register/login dengan token, membatasi route admin, dan CRUD event & jenis tiket.

### 2.1 Pesan validasi Bahasa Indonesia

Laravel tidak menyertakan terjemahan Bahasa Indonesia. Kita buat sendiri untuk aturan validasi yang dipakai saja:

📄 `backend/lang/id/validation.php`

```php
<?php

// Pesan validasi Bahasa Indonesia (hanya aturan yang dipakai di proyek ini).
// Aturan lain otomatis memakai pesan bahasa Inggris (fallback_locale).
return [
    'array' => ':attribute harus berupa daftar.',
    'confirmed' => 'Konfirmasi :attribute tidak cocok.',
    'date' => ':attribute bukan tanggal yang valid.',
    'distinct' => ':attribute tidak boleh duplikat.',
    'email' => ':attribute harus berupa alamat email yang valid.',
    'exists' => ':attribute yang dipilih tidak ditemukan.',
    'image' => ':attribute harus berupa gambar.',
    'in' => ':attribute yang dipilih tidak valid.',
    'integer' => ':attribute harus berupa angka bulat.',
    'max' => [
        'array' => ':attribute maksimal berisi :max item.',
        'file' => ':attribute maksimal :max kilobyte.',
        'numeric' => ':attribute maksimal :max.',
        'string' => ':attribute maksimal :max karakter.',
    ],
    'min' => [
        'array' => ':attribute minimal berisi :min item.',
        'file' => ':attribute minimal :min kilobyte.',
        'numeric' => ':attribute minimal :min.',
        'string' => ':attribute minimal :min karakter.',
    ],
    'required' => ':attribute wajib diisi.',
    'string' => ':attribute harus berupa teks.',
    'unique' => ':attribute sudah terdaftar.',

    // Nama field yang tampil di pesan error
    'attributes' => [
        'name' => 'Nama',
        'email' => 'Email',
        'password' => 'Password',
        'title' => 'Judul',
        'description' => 'Deskripsi',
        'venue' => 'Lokasi',
        'start_at' => 'Waktu mulai',
        'status' => 'Status',
        'banner' => 'Banner',
        'event_id' => 'Event',
        'price' => 'Harga',
        'quota' => 'Kuota',
        'items' => 'Tiket',
        'items.*.ticket_type_id' => 'Jenis tiket',
        'items.*.qty' => 'Jumlah tiket',
        'code' => 'Kode tiket',
    ],
];
```

📄 `backend/lang/id.json`

```json
{
    "(and :count more error)": "(dan :count kesalahan lainnya)",
    "(and :count more errors)": "(dan :count kesalahan lainnya)"
}
```

💡 **Penjelasan:** dengan `APP_LOCALE=id`, Laravel membaca `lang/id/validation.php`. Aturan yang tidak ada di file ini
otomatis memakai bahasa Inggris (`APP_FALLBACK_LOCALE=en`). `attributes` mengganti nama field, sehingga pesan
`The title field is required` menjadi `Judul wajib diisi.`

### 2.2 Middleware role & konfigurasi aplikasi

```bash
php artisan make:middleware RoleMiddleware
```

📄 `backend/app/Http/Middleware/RoleMiddleware.php`

```php
<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class RoleMiddleware
{
    /**
     * Pastikan user yang login memiliki role tertentu.
     * Pemakaian di route: ->middleware('role:admin')
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next, string $role): Response
    {
        if ($request->user()?->role !== $role) {
            return response()->json([
                'message' => 'Anda tidak memiliki akses ke halaman ini.',
            ], 403);
        }

        return $next($request);
    }
}
```

Daftarkan alias middleware di file bootstrap aplikasi:

📄 `backend/bootstrap/app.php`

```php
<?php

use App\Http\Middleware\RoleMiddleware;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // Daftarkan alias agar bisa dipakai di route: ->middleware('role:admin')
        $middleware->alias([
            'role' => RoleMiddleware::class,
        ]);

        // Halaman login ada di React, bukan di Laravel. Jadi request tanpa token
        // cukup dibalas 401 (JSON), jangan di-redirect ke route('login').
        $middleware->redirectGuestsTo(fn () => null);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // Error di route /api/* selalu dikembalikan dalam format JSON
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();
```

💡 **Penjelasan:**
- Parameter setelah titik dua (`role:admin`) diterima sebagai argumen `$role`.
- `redirectGuestsTo(fn () => null)`: tanpa ini, request tanpa token dari Postman (tanpa header `Accept: application/json`)
  akan error **"Route [login] not defined"** karena Laravel mencoba redirect ke halaman login yang tidak ada.
- `shouldRenderJsonWhen` memastikan semua error di `/api/*` berbentuk JSON, bukan halaman HTML.

### 2.3 Form Request (validasi)

```bash
php artisan make:request Auth/RegisterRequest
php artisan make:request Auth/LoginRequest
php artisan make:request Admin/EventRequest
php artisan make:request Admin/TicketTypeRequest
```

📄 `backend/app/Http/Requests/Auth/RegisterRequest.php`

```php
<?php

namespace App\Http\Requests\Auth;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class RegisterRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:100'],
            'email' => ['required', 'email', 'max:255', 'unique:users,email'],
            // confirmed: wajib ada field password_confirmation yang nilainya sama
            'password' => ['required', 'string', 'min:8', 'confirmed'],
        ];
    }
}
```

📄 `backend/app/Http/Requests/Auth/LoginRequest.php`

```php
<?php

namespace App\Http\Requests\Auth;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class LoginRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'email' => ['required', 'email'],
            'password' => ['required', 'string'],
        ];
    }
}
```

📄 `backend/app/Http/Requests/Admin/EventRequest.php`

```php
<?php

namespace App\Http\Requests\Admin;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

// Dipakai untuk tambah (store) dan ubah (update) event
class EventRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // pengecekan role sudah dilakukan middleware role:admin
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'title' => ['required', 'string', 'max:255'],
            'description' => ['required', 'string'],
            'venue' => ['required', 'string', 'max:255'],
            'start_at' => ['required', 'date'],
            'status' => ['required', 'in:draft,published'],
            // banner opsional: maksimal 2 MB, harus berupa gambar
            'banner' => ['nullable', 'image', 'max:2048'],
        ];
    }
}
```

📄 `backend/app/Http/Requests/Admin/TicketTypeRequest.php`

```php
<?php

namespace App\Http\Requests\Admin;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class TicketTypeRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $rules = [
            'name' => ['required', 'string', 'max:100'],
            'price' => ['required', 'integer', 'min:0'],
            'quota' => ['required', 'integer', 'min:1'],
        ];

        // event_id hanya diisi saat membuat jenis tiket baru (POST).
        // Saat update, jenis tiket tidak bisa dipindah ke event lain.
        if ($this->isMethod('post')) {
            $rules['event_id'] = ['required', 'exists:events,id'];
        }

        return $rules;
    }

    /**
     * Validasi tambahan setelah rules di atas:
     * kuota tidak boleh lebih kecil dari tiket yang sudah terjual.
     */
    public function after(): array
    {
        return [
            function (Validator $validator) {
                $ticketType = $this->route('ticket_type'); // null saat POST

                if ($ticketType && (int) $this->input('quota') < $ticketType->sold) {
                    $validator->errors()->add(
                        'quota',
                        "Kuota tidak boleh kurang dari tiket yang sudah terjual ({$ticketType->sold})."
                    );
                }
            },
        ];
    }
}
```

💡 **Penjelasan:**
- **Form Request** memindahkan validasi keluar dari controller. Jika validasi gagal, Laravel otomatis membalas
  **422** berisi `{ message, errors }`. Controller cukup memanggil `$request->validated()`.
- `authorize()` mengembalikan `true` karena pengecekan role sudah dilakukan middleware.
- `after()` di `TicketTypeRequest` adalah validasi tambahan yang butuh data database: kuota tidak boleh diturunkan
  di bawah jumlah tiket yang sudah terjual.

### 2.4 API Resource (format JSON)

```bash
php artisan make:resource UserResource
php artisan make:resource EventResource
php artisan make:resource TicketTypeResource
```

📄 `backend/app/Http/Resources/UserResource.php`

```php
<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class UserResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'email' => $this->email,
            'role' => $this->role,
        ];
    }
}
```

📄 `backend/app/Http/Resources/EventResource.php`

```php
<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class EventResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'title' => $this->title,
            'slug' => $this->slug,
            'description' => $this->description,
            'venue' => $this->venue,
            'start_at' => $this->start_at,
            'banner_url' => $this->bannerUrl(),
            'status' => $this->status,
            // whenLoaded: hanya ditampilkan jika relasi sudah di-load (with / load)
            'min_price' => $this->whenLoaded('ticketTypes', fn () => $this->ticketTypes->min('price')),
            'ticket_types' => TicketTypeResource::collection($this->whenLoaded('ticketTypes')),
            // whenHas: hanya ada jika query memakai withSum(...)
            'tickets_sold' => $this->whenHas('tickets_sold', fn () => (int) $this->tickets_sold),
            'tickets_quota' => $this->whenHas('tickets_quota', fn () => (int) $this->tickets_quota),
        ];
    }
}
```

📄 `backend/app/Http/Resources/TicketTypeResource.php`

```php
<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class TicketTypeResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'event_id' => $this->event_id,
            'name' => $this->name,
            'price' => $this->price,
            'quota' => $this->quota,
            'sold' => $this->sold,
            'remaining' => $this->remaining(),
            'event' => new EventResource($this->whenLoaded('event')),
        ];
    }
}
```

💡 **Penjelasan:**
- **API Resource** menentukan bentuk JSON yang dikirim, sehingga kolom sensitif (mis. `password`) tidak bocor
  dan format response konsisten (selalu dibungkus `data`).
- `whenLoaded('ticketTypes')`: relasi hanya ditampilkan jika sudah di-load dengan `with()`. Ini mencegah query N+1 tanpa sengaja.
- `whenHas('tickets_sold')`: kolom hasil `withSum()` hanya ditampilkan jika memang ada di query.

### 2.5 Controller auth

```bash
php artisan make:controller AuthController
```

📄 `backend/app/Http/Controllers/AuthController.php`

```php
<?php

namespace App\Http\Controllers;

use App\Http\Requests\Auth\LoginRequest;
use App\Http\Requests\Auth\RegisterRequest;
use App\Http\Resources\UserResource;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

class AuthController extends Controller
{
    // POST /api/register
    public function register(RegisterRequest $request)
    {
        // Pendaftar baru selalu menjadi customer
        $user = User::create([...$request->validated(), 'role' => 'customer']);

        $token = $user->createToken('auth')->plainTextToken;

        return (new UserResource($user))
            ->additional(['token' => $token])
            ->response()
            ->setStatusCode(201);
    }

    // POST /api/login
    public function login(LoginRequest $request)
    {
        $user = User::where('email', $request->email)->first();

        if (! $user || ! Hash::check($request->password, $user->password)) {
            throw ValidationException::withMessages([
                'email' => 'Email atau password salah.',
            ]);
        }

        $token = $user->createToken('auth')->plainTextToken;

        return (new UserResource($user))->additional(['token' => $token]);
    }

    // POST /api/logout
    public function logout(Request $request)
    {
        // Hapus token yang sedang dipakai saja (perangkat lain tetap login)
        $request->user()->currentAccessToken()->delete();

        return response()->json(['message' => 'Berhasil logout.']);
    }

    // GET /api/me
    public function me(Request $request)
    {
        return new UserResource($request->user());
    }
}
```

💡 **Penjelasan:**
- `createToken('auth')->plainTextToken` menghasilkan token seperti `1|AbCd...`. React menyimpannya lalu mengirimnya di header
  `Authorization: Bearer <token>`.
- `additional(['token' => ...])` menambahkan field di luar `data`, hasilnya `{ "data": {...user}, "token": "..." }`.
- Pesan login salah sengaja dibuat umum ("Email atau password salah") agar penyerang tidak tahu email mana yang terdaftar.

### 2.6 Controller event (publik & admin)

```bash
php artisan make:controller EventController
php artisan make:controller Admin/EventController
php artisan make:controller Admin/TicketTypeController
```

📄 `backend/app/Http/Controllers/EventController.php`

```php
<?php

namespace App\Http\Controllers;

use App\Http\Resources\EventResource;
use App\Models\Event;
use Illuminate\Http\Request;

// Endpoint publik (tanpa login) untuk halaman Home & Detail Event
class EventController extends Controller
{
    // GET /api/events?search=musik
    public function index(Request $request)
    {
        $events = Event::published()
            ->with('ticketTypes')
            ->when($request->search, function ($query, $search) {
                $query->where(function ($q) use ($search) {
                    $q->where('title', 'like', "%{$search}%")
                        ->orWhere('venue', 'like', "%{$search}%");
                });
            })
            ->orderBy('start_at')
            ->get();

        return EventResource::collection($events);
    }

    // GET /api/events/{slug}
    public function show(string $slug)
    {
        $event = Event::published()
            ->with('ticketTypes')
            ->where('slug', $slug)
            ->firstOrFail(); // otomatis 404 jika tidak ditemukan

        return new EventResource($event);
    }
}
```

📄 `backend/app/Http/Controllers/Admin/EventController.php`

```php
<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\EventRequest;
use App\Http\Resources\EventResource;
use App\Models\Event;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class EventController extends Controller
{
    // GET /api/admin/events
    public function index()
    {
        $events = Event::query()
            // withSum: hitung total kolom di relasi tanpa me-load semua datanya
            ->withSum('ticketTypes as tickets_sold', 'sold')
            ->withSum('ticketTypes as tickets_quota', 'quota')
            ->latest()
            ->get();

        return EventResource::collection($events);
    }

    // POST /api/admin/events (multipart/form-data karena ada upload banner)
    public function store(EventRequest $request)
    {
        $data = $request->validated();
        $data['slug'] = $this->uniqueSlug($data['title']);

        if ($request->hasFile('banner')) {
            // Simpan ke storage/app/public/banners, hasilnya path: banners/xxxx.jpg
            $data['banner'] = $request->file('banner')->store('banners', 'public');
        }

        $event = Event::create($data);

        return (new EventResource($event))->response()->setStatusCode(201);
    }

    // GET /api/admin/events/{id}
    public function show(Event $event)
    {
        return new EventResource($event->load('ticketTypes'));
    }

    // PUT /api/admin/events/{id}
    // Catatan: upload file + PUT tidak didukung PHP, jadi dari React kirim
    // POST dengan field _method=PUT (method spoofing Laravel).
    public function update(EventRequest $request, Event $event)
    {
        $data = $request->validated();

        if ($request->hasFile('banner')) {
            $this->deleteBanner($event);
            $data['banner'] = $request->file('banner')->store('banners', 'public');
        } else {
            unset($data['banner']); // banner lama tetap dipakai
        }

        // Slug sengaja tidak diubah agar link event yang sudah dibagikan tetap berfungsi
        $event->update($data);

        return new EventResource($event->load('ticketTypes'));
    }

    // DELETE /api/admin/events/{id}
    public function destroy(Event $event)
    {
        if ($event->ticketTypes()->whereHas('orderItems')->exists()) {
            return response()->json([
                'message' => 'Event sudah memiliki transaksi sehingga tidak bisa dihapus. Ubah status menjadi draft.',
            ], 422);
        }

        $this->deleteBanner($event);
        $event->delete(); // ticket_types ikut terhapus (cascadeOnDelete)

        return response()->json(['message' => 'Event berhasil dihapus.']);
    }

    // "Konser Musik" -> "konser-musik", jika sudah dipakai -> "konser-musik-2"
    private function uniqueSlug(string $title): string
    {
        $base = Str::slug($title);
        $slug = $base;
        $i = 2;

        while (Event::where('slug', $slug)->exists()) {
            $slug = "{$base}-{$i}";
            $i++;
        }

        return $slug;
    }

    private function deleteBanner(Event $event): void
    {
        // Banner dari seeder berupa URL internet, tidak perlu dihapus
        if ($event->banner && ! Str::startsWith($event->banner, 'http')) {
            Storage::disk('public')->delete($event->banner);
        }
    }
}
```

📄 `backend/app/Http/Controllers/Admin/TicketTypeController.php`

```php
<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\TicketTypeRequest;
use App\Http\Resources\TicketTypeResource;
use App\Models\TicketType;
use Illuminate\Http\Request;

class TicketTypeController extends Controller
{
    // GET /api/admin/ticket-types?event_id=1
    public function index(Request $request)
    {
        $ticketTypes = TicketType::with('event')
            ->when($request->event_id, fn ($query, $eventId) => $query->where('event_id', $eventId))
            ->orderBy('price')
            ->get();

        return TicketTypeResource::collection($ticketTypes);
    }

    // POST /api/admin/ticket-types
    public function store(TicketTypeRequest $request)
    {
        $ticketType = TicketType::create($request->validated());

        return (new TicketTypeResource($ticketType))->response()->setStatusCode(201);
    }

    // GET /api/admin/ticket-types/{id}
    public function show(TicketType $ticketType)
    {
        return new TicketTypeResource($ticketType->load('event'));
    }

    // PUT /api/admin/ticket-types/{id}
    public function update(TicketTypeRequest $request, TicketType $ticketType)
    {
        $ticketType->update($request->validated());

        return new TicketTypeResource($ticketType);
    }

    // DELETE /api/admin/ticket-types/{id}
    public function destroy(TicketType $ticketType)
    {
        if ($ticketType->orderItems()->exists()) {
            return response()->json([
                'message' => 'Jenis tiket sudah pernah dipesan sehingga tidak bisa dihapus.',
            ], 422);
        }

        $ticketType->delete();

        return response()->json(['message' => 'Jenis tiket berhasil dihapus.']);
    }
}
```

💡 **Penjelasan:**
- Endpoint publik memakai `Event::published()` sehingga event draft tidak bisa diakses dari luar (404).
- Upload banner: `$request->file('banner')->store('banners', 'public')` menyimpan ke `storage/app/public/banners`
  dan mengembalikan path-nya, misalnya `banners/abc.jpg`.
- **Method spoofing**: PHP hanya membaca file upload dari request `POST`. Untuk update dengan file, React mengirim
  `POST` + field `_method=PUT`, lalu Laravel memperlakukannya sebagai `PUT`.
- Slug dibuat otomatis dan dijaga unik (`konser-musik`, `konser-musik-2`, dst.).
- Hapus event/jenis tiket ditolak (422) jika sudah ada transaksi, demi menjaga riwayat.

### 2.7 Route API (versi P2)

📄 `backend/routes/api.php`

```php
<?php

use App\Http\Controllers\Admin;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\EventController;
use Illuminate\Support\Facades\Route;

/*
| Semua route di file ini otomatis berawalan /api
*/

// ---------- Publik (tanpa login) ----------
Route::get('/events', [EventController::class, 'index']);
Route::get('/events/{slug}', [EventController::class, 'show']);

Route::post('/register', [AuthController::class, 'register']);
Route::post('/login', [AuthController::class, 'login']);

// ---------- Wajib login (token Sanctum) ----------
Route::middleware('auth:sanctum')->group(function () {
    Route::post('/logout', [AuthController::class, 'logout']);
    Route::get('/me', [AuthController::class, 'me']);

    // Admin: prefix /api/admin + wajib role admin
    Route::middleware('role:admin')->prefix('admin')->group(function () {
        Route::apiResource('events', Admin\EventController::class);
        Route::apiResource('ticket-types', Admin\TicketTypeController::class);
    });
});
```

Aktifkan link storage (agar banner bisa diakses lewat URL), lalu jalankan server:

```bash
php artisan storage:link
php artisan route:list --path=api
php artisan serve
```

💡 **Penjelasan:**
- `apiResource` otomatis membuat 5 route: `index`, `store`, `show`, `update`, `destroy`.
- `use App\Http\Controllers\Admin;` mengimpor *namespace*, sehingga kita bisa menulis `Admin\EventController::class`.
- `storage:link` membuat shortcut `public/storage` → `storage/app/public`.

### 2.8 Uji dengan Postman

1. Import 📄 `docs/tiket-event.postman_collection.json` ke Postman (**Import → File**).
2. Jalankan **1. Auth → Login Customer** dan **Login Admin**. Token tersimpan otomatis ke *Collection Variables*.
3. Coba **2. Publik** dan sebagian request di **6. Admin** (Daftar Event, Tambah Event, Jenis Tiket).

Jika ingin mengetik manual, gunakan header `Accept: application/json` dan `Authorization: Bearer <token>`.

| Uji | Hasil yang diharapkan |
|---|---|
| `GET /api/me` tanpa token | 401 `Unauthenticated.` |
| `GET /api/admin/events` dengan token customer | 403 `Anda tidak memiliki akses ke halaman ini.` |
| `POST /api/register` dengan body kosong | 422 + pesan Bahasa Indonesia |
| `GET /api/events/pameran-seni-rupa-nusantara` | 404 (event draft) |

### 🧑‍🏫 Catatan Mengajar P2

- Jelaskan perbedaan **401** (belum login) dan **403** (sudah login tapi tidak berhak).
- Bandingkan isi JSON **dengan** dan **tanpa** API Resource. Tunjukkan bahwa tanpa Resource, kolom tak penting ikut terkirim.
- Demo upload banner di Postman: **Body → form-data**, ubah tipe field `banner` menjadi **File**.

### ✅ Checkpoint P2

- [ ] Register & login mengembalikan token
- [ ] Route admin menolak customer (403)
- [ ] CRUD event (dengan banner) dan jenis tiket berjalan di Postman

---

## P3 — React: Setup, Layout, Auth, Daftar & Detail Event

**Tujuan:** membuat proyek React, memasang Tailwind, menyusun layout, login/register, halaman Home dan Detail Event.

### 3.1 Membuat proyek React

Dari folder root proyek (sejajar dengan `backend`):

```bash
npm create vite@latest frontend -- --template react
cd frontend
npm install
npm install axios react-router lucide-react
npm install tailwindcss @tailwindcss/vite
```

Saat `npm create vite` berjalan, jawab dua pertanyaan berikut:

- **Which linter to use?** → pilih **Oxlint** (proyek ini memakai `npm run lint` = `oxlint`).
- **Install with npm and start now?** → pilih **No**, karena paket dipasang dengan perintah berikutnya.

Hapus file contoh yang tidak dipakai: `src/App.css`, folder `src/assets`, dan `public/icons.svg`.

💡 **Penjelasan paket:**
- `axios` untuk request HTTP ke Laravel.
- `react-router` untuk routing (versi 7 ke atas cukup memasang `react-router`, tidak perlu `react-router-dom`).
- `lucide-react` untuk ikon SVG.
- `tailwindcss` + `@tailwindcss/vite` untuk Tailwind CSS v4. Tidak perlu `tailwind.config.js` lagi.

### 3.2 Konfigurasi Vite, Tailwind & environment

📄 `frontend/vite.config.js`

```js
import tailwindcss from '@tailwindcss/vite'
import react from '@vitejs/plugin-react'
import { defineConfig } from 'vite'

// https://vite.dev/config/
export default defineConfig({
  plugins: [react(), tailwindcss()],
})
```

📄 `frontend/index.html`

```html
<!doctype html>
<html lang="id">
  <head>
    <meta charset="UTF-8" />
    <link rel="icon" type="image/svg+xml" href="/favicon.svg" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <link rel="preconnect" href="https://fonts.googleapis.com" />
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin />
    <link
      href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap"
      rel="stylesheet"
    />
    <title>TiketEvent</title>
  </head>
  <body>
    <div id="root"></div>
    <script type="module" src="/src/main.jsx"></script>
  </body>
</html>
```

📄 `frontend/src/index.css`

```css
@import 'tailwindcss';

/* Ganti font default Tailwind menjadi Inter (dimuat di index.html) */
@theme {
  --font-sans: 'Inter', ui-sans-serif, system-ui, sans-serif;
}

/*
  Class komponen yang sering dipakai, supaya JSX tidak terlalu panjang.
  Contoh pemakaian: <button className="btn btn-primary">Simpan</button>
*/
@layer components {
  .btn {
    @apply inline-flex items-center justify-center gap-2 rounded-xl px-4 py-2.5 text-sm font-semibold transition focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-indigo-500 disabled:cursor-not-allowed disabled:opacity-60;
  }
  .btn-primary {
    @apply bg-indigo-600 text-white shadow-sm hover:bg-indigo-700;
  }
  .btn-secondary {
    @apply border border-slate-200 bg-white text-slate-700 shadow-sm hover:bg-slate-50;
  }
  .btn-danger {
    @apply bg-rose-600 text-white shadow-sm hover:bg-rose-700;
  }
  .btn-ghost {
    @apply text-slate-600 hover:bg-slate-100 hover:text-slate-900;
  }
  .card {
    @apply rounded-2xl border border-slate-200/80 bg-white shadow-sm;
  }
  .label {
    @apply mb-1.5 block text-sm font-medium text-slate-700;
  }
  .input {
    @apply block w-full rounded-xl border border-slate-300 bg-white px-3.5 py-2.5 text-sm text-slate-900 shadow-sm placeholder:text-slate-400 focus:border-indigo-500 focus:ring-4 focus:ring-indigo-500/15 focus:outline-none;
  }
  .input-error {
    @apply border-rose-400 focus:border-rose-500 focus:ring-rose-500/15;
  }
}

body {
  @apply bg-slate-50 text-slate-900 antialiased;
}
```

📄 `frontend/.env` (dan salin ke `.env.example` dengan Client Key dikosongkan):

```env
# Alamat API Laravel
VITE_API_URL=http://localhost:8000/api

# Client Key Midtrans (aman berada di frontend)
VITE_MIDTRANS_CLIENT_KEY=SB-Mid-client-xxxxxxxxxxxxxxxx
VITE_MIDTRANS_SNAP_URL=https://app.sandbox.midtrans.com/snap/snap.js
```

Tambahkan `.env` ke 📄 `frontend/.gitignore` (template Vite belum memasukkannya):

```gitignore
# Environment (jangan di-commit)
.env
```

💡 **Penjelasan:**
- Tailwind v4 cukup di-*import* di CSS (`@import 'tailwindcss'`). Kustomisasi seperti font dilakukan di blok `@theme`.
- Class `.btn`, `.card`, `.input` dibuat dengan `@apply` agar JSX tidak terlalu panjang dan tampilan seragam.
- Variabel env Vite **wajib** berawalan `VITE_` agar bisa dibaca di kode (`import.meta.env.VITE_API_URL`).
  Setelah mengubah `.env`, **restart** `npm run dev`.

### 3.3 Helper: axios & format

📄 `frontend/src/lib/api.js`

```js
import axios from 'axios'

// Satu instance axios untuk semua request ke Laravel
const api = axios.create({
  baseURL: import.meta.env.VITE_API_URL, // http://localhost:8000/api
  headers: { Accept: 'application/json' },
})

// Interceptor: otomatis menyisipkan token Sanctum di setiap request
api.interceptors.request.use((config) => {
  const token = localStorage.getItem('token')
  if (token) {
    config.headers.Authorization = `Bearer ${token}`
  }
  return config
})

// Ambil pesan error dari response Laravel ({ message: '...' })
export function getErrorMessage(error) {
  return error.response?.data?.message || 'Terjadi kesalahan, silakan coba lagi.'
}

// Ambil error validasi per field ({ errors: { email: ['...'] } })
export function getFieldErrors(error) {
  return error.response?.data?.errors || {}
}

export default api
```

📄 `frontend/src/lib/format.js`

```js
// Kumpulan fungsi bantu untuk menampilkan angka & tanggal dalam format Indonesia

// 150000 -> "Rp 150.000"
export function formatRupiah(value) {
  return new Intl.NumberFormat('id-ID', {
    style: 'currency',
    currency: 'IDR',
    maximumFractionDigits: 0,
  }).format(value ?? 0)
}

// "2026-10-28T12:00:00Z" -> "Rabu, 28 Oktober 2026 pukul 19.00"
export function formatDateTime(iso) {
  return new Intl.DateTimeFormat('id-ID', { dateStyle: 'full', timeStyle: 'short' }).format(
    new Date(iso),
  )
}

// "2026-10-28T12:00:00Z" -> "28 Okt 2026, 19.00"
export function formatShortDateTime(iso) {
  return new Intl.DateTimeFormat('id-ID', {
    day: 'numeric',
    month: 'short',
    year: 'numeric',
    hour: '2-digit',
    minute: '2-digit',
  }).format(new Date(iso))
}

// Untuk badge tanggal di kartu event: { day: "28", month: "OKT" }
export function dateParts(iso) {
  const date = new Date(iso)
  return {
    day: date.getDate(),
    month: new Intl.DateTimeFormat('id-ID', { month: 'short' }).format(date).toUpperCase(),
  }
}

// Nilai untuk <input type="datetime-local">, contoh: "2026-10-28T19:00"
export function toDateTimeLocal(iso) {
  const date = new Date(iso)
  const pad = (n) => String(n).padStart(2, '0')
  return `${date.getFullYear()}-${pad(date.getMonth() + 1)}-${pad(date.getDate())}T${pad(
    date.getHours(),
  )}:${pad(date.getMinutes())}`
}
```

💡 **Penjelasan:**
- **Interceptor** menyisipkan token ke setiap request, sehingga tidak perlu menulis header di setiap halaman.
- `Intl.NumberFormat('id-ID')` dan `Intl.DateTimeFormat('id-ID')` adalah fitur bawaan JavaScript untuk format Rupiah dan tanggal Indonesia.

### 3.4 AuthContext (state login global)

📄 `frontend/src/context/AuthContext.jsx`

```jsx
import { createContext, useContext, useEffect, useState } from 'react'
import api from '../lib/api'

const AuthContext = createContext(null)

export function AuthProvider({ children }) {
  const [user, setUser] = useState(null)
  // loading = true selama kita mengecek token yang tersimpan ke /api/me
  const [loading, setLoading] = useState(() => Boolean(localStorage.getItem('token')))

  // Saat aplikasi pertama dibuka: jika ada token, ambil data user
  useEffect(() => {
    if (!localStorage.getItem('token')) return

    api
      .get('/me')
      .then((res) => setUser(res.data.data))
      .catch(() => localStorage.removeItem('token')) // token sudah tidak valid
      .finally(() => setLoading(false))
  }, [])

  async function login(email, password) {
    const res = await api.post('/login', { email, password })
    localStorage.setItem('token', res.data.token)
    setUser(res.data.data)
    return res.data.data
  }

  async function register(form) {
    const res = await api.post('/register', form)
    localStorage.setItem('token', res.data.token)
    setUser(res.data.data)
    return res.data.data
  }

  async function logout() {
    try {
      await api.post('/logout')
    } finally {
      localStorage.removeItem('token')
      setUser(null)
    }
  }

  // React 19: context bisa langsung dipakai sebagai provider
  // (versi lama: <AuthContext.Provider value={...}>)
  return <AuthContext value={{ user, loading, login, register, logout }}>{children}</AuthContext>
}

// Hook agar komponen cukup menulis: const { user } = useAuth()
// eslint-disable-next-line react/only-export-components
export function useAuth() {
  return useContext(AuthContext)
}
```

💡 **Penjelasan:**
- **Context** membuat data `user` bisa dipakai di komponen mana pun lewat `useAuth()`, tanpa *prop drilling*.
- Token disimpan di `localStorage` agar tetap login setelah refresh. Saat aplikasi dibuka, token dicek ke `/api/me`.
- `loading` mencegah halaman terlindungi langsung me-redirect ke login sebelum pengecekan token selesai.

### 3.5 Komponen UI

📄 `frontend/src/components/Loading.jsx`

```jsx
import { LoaderCircle } from 'lucide-react'

// Ikon berputar kecil, mis. di dalam tombol
export function Spinner({ className = 'size-4' }) {
  return <LoaderCircle className={`animate-spin ${className}`} />
}

// Loading satu halaman penuh
export default function PageLoader({ text = 'Memuat data...' }) {
  return (
    <div className="flex min-h-[40vh] flex-col items-center justify-center gap-3 text-slate-500">
      <Spinner className="size-7 text-indigo-600" />
      <p className="text-sm">{text}</p>
    </div>
  )
}
```

📄 `frontend/src/components/Alert.jsx`

```jsx
import { CircleAlert, CircleCheck, Info } from 'lucide-react'

const styles = {
  error: { box: 'border-rose-200 bg-rose-50 text-rose-800', Icon: CircleAlert },
  success: { box: 'border-emerald-200 bg-emerald-50 text-emerald-800', Icon: CircleCheck },
  info: { box: 'border-indigo-200 bg-indigo-50 text-indigo-800', Icon: Info },
}

// Kotak pesan. Contoh: <Alert type="error">Email salah</Alert>
export default function Alert({ type = 'info', children }) {
  if (!children) return null
  const { box, Icon } = styles[type]

  return (
    <div className={`flex items-start gap-3 rounded-xl border px-4 py-3 text-sm ${box}`}>
      <Icon className="mt-0.5 size-4 shrink-0" />
      <div>{children}</div>
    </div>
  )
}
```

📄 `frontend/src/components/EmptyState.jsx`

```jsx
import { Inbox } from 'lucide-react'

// Tampilan ketika data kosong
export default function EmptyState({ icon: Icon = Inbox, title, description, action }) {
  return (
    <div className="card flex flex-col items-center px-6 py-14 text-center">
      <div className="mb-4 rounded-2xl bg-indigo-50 p-4 text-indigo-600">
        <Icon className="size-7" />
      </div>
      <h3 className="text-base font-semibold text-slate-900">{title}</h3>
      {description && <p className="mt-1 max-w-sm text-sm text-slate-500">{description}</p>}
      {action && <div className="mt-6">{action}</div>}
    </div>
  )
}
```

📄 `frontend/src/components/StatusBadge.jsx`

```jsx
// Label status dengan warna. Warna selalu ditemani teks, tidak hanya warna saja.
const statuses = {
  pending: { label: 'Menunggu Bayar', className: 'bg-amber-50 text-amber-700 ring-amber-600/20' },
  paid: { label: 'Lunas', className: 'bg-emerald-50 text-emerald-700 ring-emerald-600/20' },
  expired: { label: 'Kedaluwarsa', className: 'bg-slate-100 text-slate-600 ring-slate-500/20' },
  failed: { label: 'Gagal', className: 'bg-rose-50 text-rose-700 ring-rose-600/20' },
  published: { label: 'Tayang', className: 'bg-emerald-50 text-emerald-700 ring-emerald-600/20' },
  draft: { label: 'Draft', className: 'bg-slate-100 text-slate-600 ring-slate-500/20' },
}

export default function StatusBadge({ status }) {
  const { label, className } = statuses[status] ?? { label: status, className: 'bg-slate-100' }

  return (
    <span
      className={`inline-flex items-center gap-1.5 rounded-full px-2.5 py-0.5 text-xs font-medium ring-1 ring-inset ${className}`}
    >
      <span className="size-1.5 rounded-full bg-current" />
      {label}
    </span>
  )
}
```

📄 `frontend/src/components/PageHeader.jsx`

```jsx
// Judul halaman yang seragam (dipakai di halaman customer & admin)
export default function PageHeader({ title, description, action }) {
  return (
    <div className="mb-6 flex flex-col gap-4 sm:flex-row sm:items-end sm:justify-between">
      <div>
        <h1 className="text-2xl font-bold tracking-tight text-slate-900">{title}</h1>
        {description && <p className="mt-1 text-sm text-slate-500">{description}</p>}
      </div>
      {action}
    </div>
  )
}
```

📄 `frontend/src/components/EventCard.jsx`

```jsx
import { MapPin, Ticket } from 'lucide-react'
import { Link } from 'react-router'
import { dateParts, formatRupiah, formatShortDateTime } from '../lib/format'

// Gambar banner event. Jika tidak ada banner, tampilkan gradasi.
export function EventBanner({ event, className = '' }) {
  if (event.banner_url) {
    return (
      <img
        src={event.banner_url}
        alt={event.title}
        className={`h-full w-full object-cover ${className}`}
      />
    )
  }

  return (
    <div
      className={`flex h-full w-full items-center justify-center bg-linear-to-br from-indigo-500 via-violet-500 to-fuchsia-500 ${className}`}
    >
      <Ticket className="size-12 text-white/70" />
    </div>
  )
}

export default function EventCard({ event }) {
  const { day, month } = dateParts(event.start_at)
  const soldOut = event.ticket_types?.every((type) => type.remaining === 0)

  return (
    <Link
      to={`/events/${event.slug}`}
      className="group card overflow-hidden transition hover:-translate-y-1 hover:shadow-lg hover:shadow-slate-200"
    >
      <div className="relative aspect-[2/1] overflow-hidden bg-slate-100">
        <EventBanner event={event} className="transition duration-500 group-hover:scale-105" />

        {/* Badge tanggal */}
        <div className="absolute top-3 left-3 rounded-xl bg-white/95 px-3 py-1.5 text-center shadow-sm backdrop-blur">
          <div className="text-lg leading-none font-bold text-slate-900">{day}</div>
          <div className="text-[10px] font-semibold tracking-wider text-indigo-600">{month}</div>
        </div>

        {soldOut && (
          <span className="absolute top-3 right-3 rounded-full bg-slate-900/80 px-3 py-1 text-xs font-semibold text-white">
            Habis
          </span>
        )}
      </div>

      <div className="p-5">
        <p className="text-xs font-medium text-indigo-600">{formatShortDateTime(event.start_at)}</p>
        <h3 className="mt-1 line-clamp-1 text-lg font-semibold text-slate-900 group-hover:text-indigo-600">
          {event.title}
        </h3>
        <p className="mt-1 flex items-center gap-1.5 text-sm text-slate-500">
          <MapPin className="size-4 shrink-0" />
          <span className="line-clamp-1">{event.venue}</span>
        </p>

        <div className="mt-4 flex items-center justify-between border-t border-slate-100 pt-4">
          <span className="text-xs text-slate-500">Mulai dari</span>
          <span className="font-semibold text-slate-900">
            {event.min_price != null ? formatRupiah(event.min_price) : '-'}
          </span>
        </div>
      </div>
    </Link>
  )
}
```

📄 `frontend/src/components/Navbar.jsx`

```jsx
import { LayoutDashboard, LogOut, Menu, Ticket, X } from 'lucide-react'
import { useState } from 'react'
import { Link, NavLink, useNavigate } from 'react-router'
import { useAuth } from '../context/AuthContext'

// Logo aplikasi, juga dipakai di halaman login & admin
export function Logo() {
  return (
    <Link to="/" className="flex items-center gap-2 font-bold text-slate-900">
      <span className="rounded-xl bg-indigo-600 p-1.5 text-white shadow-sm shadow-indigo-200">
        <Ticket className="size-5" />
      </span>
      <span className="text-lg tracking-tight">
        Tiket<span className="text-indigo-600">Event</span>
      </span>
    </Link>
  )
}

// className NavLink bisa berupa fungsi: isActive = true jika URL sedang dibuka
const navClass = ({ isActive }) =>
  `rounded-lg px-3 py-2 text-sm font-medium transition ${
    isActive ? 'bg-indigo-50 text-indigo-700' : 'text-slate-600 hover:text-slate-900'
  }`

export default function Navbar() {
  const { user, logout } = useAuth()
  const navigate = useNavigate()
  const [open, setOpen] = useState(false) // menu mobile

  async function handleLogout() {
    await logout()
    navigate('/login')
  }

  const links = (
    <>
      <NavLink to="/" end className={navClass} onClick={() => setOpen(false)}>
        Jelajahi Event
      </NavLink>
      {user && (
        <>
          <NavLink to="/my-tickets" className={navClass} onClick={() => setOpen(false)}>
            Tiket Saya
          </NavLink>
          <NavLink to="/orders" className={navClass} onClick={() => setOpen(false)}>
            Pesanan
          </NavLink>
        </>
      )}
      {user?.role === 'admin' && (
        <NavLink to="/admin" className={navClass} onClick={() => setOpen(false)}>
          <span className="inline-flex items-center gap-1.5">
            <LayoutDashboard className="size-4" /> Admin
          </span>
        </NavLink>
      )}
    </>
  )

  return (
    <header className="sticky top-0 z-40 border-b border-slate-200/70 bg-white/80 backdrop-blur-lg">
      <nav className="mx-auto flex h-16 max-w-6xl items-center justify-between gap-4 px-4 sm:px-6">
        <Logo />

        <div className="hidden items-center gap-1 md:flex">{links}</div>

        <div className="hidden items-center gap-2 md:flex">
          {user ? (
            <>
              <div className="flex items-center gap-2 rounded-full bg-slate-100 py-1 pr-3 pl-1">
                <span className="flex size-7 items-center justify-center rounded-full bg-indigo-600 text-xs font-bold text-white">
                  {user.name.charAt(0).toUpperCase()}
                </span>
                <span className="text-sm font-medium text-slate-700">{user.name}</span>
              </div>
              <button onClick={handleLogout} className="btn btn-ghost px-3" title="Keluar">
                <LogOut className="size-4" />
              </button>
            </>
          ) : (
            <>
              <Link to="/login" className="btn btn-ghost">
                Masuk
              </Link>
              <Link to="/register" className="btn btn-primary">
                Daftar
              </Link>
            </>
          )}
        </div>

        {/* Tombol menu untuk layar kecil */}
        <button className="btn btn-ghost px-2 md:hidden" onClick={() => setOpen(!open)}>
          {open ? <X className="size-5" /> : <Menu className="size-5" />}
        </button>
      </nav>

      {open && (
        <div className="space-y-3 border-t border-slate-200 bg-white px-4 py-4 md:hidden">
          <div className="flex flex-col gap-1">{links}</div>
          <div className="border-t border-slate-100 pt-3">
            {user ? (
              <button onClick={handleLogout} className="btn btn-secondary w-full">
                <LogOut className="size-4" /> Keluar ({user.name})
              </button>
            ) : (
              <div className="grid grid-cols-2 gap-2">
                <Link to="/login" className="btn btn-secondary" onClick={() => setOpen(false)}>
                  Masuk
                </Link>
                <Link to="/register" className="btn btn-primary" onClick={() => setOpen(false)}>
                  Daftar
                </Link>
              </div>
            )}
          </div>
        </div>
      )}
    </header>
  )
}
```

📄 `frontend/src/components/AuthCard.jsx`

```jsx
import { Logo } from './Navbar'

// Bingkai kartu untuk halaman Login & Register
export default function AuthCard({ title, subtitle, children, footer }) {
  return (
    <div className="relative flex min-h-[calc(100vh-8rem)] items-center justify-center overflow-hidden px-4 py-12">
      {/* Hiasan latar belakang */}
      <div className="absolute top-10 -left-24 size-80 rounded-full bg-indigo-200/50 blur-3xl" />
      <div className="absolute -right-24 bottom-0 size-80 rounded-full bg-fuchsia-200/40 blur-3xl" />

      <div className="relative w-full max-w-md">
        <div className="mb-6 flex justify-center">
          <Logo />
        </div>
        <div className="card p-8 shadow-xl shadow-slate-200/60">
          <h1 className="text-2xl font-bold tracking-tight text-slate-900">{title}</h1>
          <p className="mt-1 text-sm text-slate-500">{subtitle}</p>
          <div className="mt-6">{children}</div>
        </div>
        {footer && <p className="mt-6 text-center text-sm text-slate-500">{footer}</p>}
      </div>
    </div>
  )
}
```

📄 `frontend/src/layouts/MainLayout.jsx`

```jsx
import { Outlet } from 'react-router'
import Navbar from '../components/Navbar'

const YEAR = new Date().getFullYear()

// Layout untuk halaman publik & customer: navbar di atas, footer di bawah
export default function MainLayout() {
  return (
    <div className="flex min-h-screen flex-col">
      <Navbar />

      <main className="flex-1">
        <Outlet />
      </main>

      <footer className="border-t border-slate-200 bg-white">
        <div className="mx-auto flex max-w-6xl flex-col items-center justify-between gap-2 px-4 py-6 text-sm text-slate-500 sm:flex-row sm:px-6">
          <p>© {YEAR} TiketEvent. Final Project Bootcamp Fullstack.</p>
          <p>Pembayaran diproses oleh Midtrans (Sandbox)</p>
        </div>
      </footer>
    </div>
  )
}
```

💡 **Penjelasan:**
- **Komponen kecil yang dipakai ulang** (Alert, EmptyState, StatusBadge) membuat halaman lebih ringkas dan konsisten.
- `NavLink` memberi tahu link mana yang aktif lewat `isActive`, sehingga menu aktif bisa diberi warna.
- `<Outlet />` di layout adalah tempat halaman anak (child route) dirender.
- Link "Tiket Saya", "Pesanan", dan "Admin" baru berfungsi setelah P4–P8. Sebelum itu akan tampil halaman 404.

### 3.6 Halaman

📄 `frontend/src/pages/Home.jsx`

```jsx
import { CalendarDays, Search } from 'lucide-react'
import { useEffect, useState } from 'react'
import { useSearchParams } from 'react-router'
import Alert from '../components/Alert'
import EmptyState from '../components/EmptyState'
import EventCard from '../components/EventCard'
import api from '../lib/api'

export default function Home() {
  const [events, setEvents] = useState([])
  const [loading, setLoading] = useState(true)
  const [error, setError] = useState('')

  // Kata kunci disimpan di URL (?search=musik) supaya bisa dibagikan/di-refresh
  const [searchParams, setSearchParams] = useSearchParams()
  const search = searchParams.get('search') ?? ''
  const [keyword, setKeyword] = useState(search)

  // Ambil data setiap kali kata kunci di URL berubah
  useEffect(() => {
    api
      .get('/events', { params: { search } })
      .then((res) => {
        setEvents(res.data.data)
        setError('')
      })
      .catch(() => setError('Gagal memuat event. Pastikan server Laravel sudah berjalan.'))
      .finally(() => setLoading(false))
  }, [search])

  function handleSearch(e) {
    e.preventDefault()
    if (keyword === search) return
    setLoading(true)
    setSearchParams(keyword ? { search: keyword } : {})
  }

  return (
    <>
      {/* Hero */}
      <section className="relative overflow-hidden bg-linear-to-br from-indigo-600 via-indigo-700 to-violet-700">
        <div className="absolute -top-24 -right-24 size-96 rounded-full bg-fuchsia-500/30 blur-3xl" />
        <div className="absolute -bottom-32 -left-20 size-96 rounded-full bg-sky-400/20 blur-3xl" />

        <div className="relative mx-auto max-w-6xl px-4 py-20 sm:px-6 sm:py-24">
          <span className="inline-flex items-center gap-2 rounded-full bg-white/10 px-3 py-1 text-xs font-medium text-indigo-100 ring-1 ring-white/20">
            <CalendarDays className="size-3.5" /> Konser · Seminar · Workshop
          </span>
          <h1 className="mt-5 max-w-2xl text-4xl font-extrabold tracking-tight text-white sm:text-5xl">
            Temukan event seru, pesan tiketnya dalam hitungan detik.
          </h1>
          <p className="mt-4 max-w-xl text-lg text-indigo-100">
            Bayar dengan transfer bank, e-wallet, atau QRIS. Tiket QR langsung terbit setelah
            pembayaran berhasil.
          </p>

          <form
            onSubmit={handleSearch}
            className="mt-8 flex max-w-xl gap-2 rounded-2xl bg-white p-2 shadow-xl shadow-indigo-900/20"
          >
            <div className="flex flex-1 items-center gap-2 pl-3">
              <Search className="size-5 text-slate-400" />
              <input
                type="text"
                value={keyword}
                onChange={(e) => setKeyword(e.target.value)}
                placeholder="Cari nama event atau kota..."
                className="w-full bg-transparent py-2 text-sm text-slate-900 placeholder:text-slate-400 focus:outline-none"
              />
            </div>
            <button type="submit" className="btn btn-primary">
              Cari
            </button>
          </form>
        </div>
      </section>

      {/* Daftar event */}
      <section className="mx-auto max-w-6xl px-4 py-12 sm:px-6">
        <div className="mb-6 flex items-end justify-between">
          <div>
            <h2 className="text-2xl font-bold tracking-tight text-slate-900">
              {search ? `Hasil pencarian "${search}"` : 'Event Mendatang'}
            </h2>
            <p className="mt-1 text-sm text-slate-500">
              {loading ? 'Memuat...' : `${events.length} event tersedia`}
            </p>
          </div>
        </div>

        {error && <Alert type="error">{error}</Alert>}

        {loading ? (
          <div className="grid gap-6 sm:grid-cols-2 lg:grid-cols-3">
            {[1, 2, 3].map((i) => (
              // Skeleton: kotak abu-abu berkedip selama data dimuat
              <div key={i} className="card animate-pulse overflow-hidden">
                <div className="aspect-[2/1] bg-slate-200" />
                <div className="space-y-3 p-5">
                  <div className="h-3 w-1/3 rounded bg-slate-200" />
                  <div className="h-5 w-3/4 rounded bg-slate-200" />
                  <div className="h-3 w-1/2 rounded bg-slate-200" />
                </div>
              </div>
            ))}
          </div>
        ) : events.length === 0 && !error ? (
          <EmptyState
            icon={CalendarDays}
            title="Event tidak ditemukan"
            description="Coba kata kunci lain atau kembali lagi nanti."
          />
        ) : (
          <div className="grid gap-6 sm:grid-cols-2 lg:grid-cols-3">
            {events.map((event) => (
              <EventCard key={event.id} event={event} />
            ))}
          </div>
        )}
      </section>
    </>
  )
}
```

📄 `frontend/src/pages/EventDetail.jsx`

```jsx
import { ArrowLeft, CalendarDays, MapPin, Minus, Plus, SearchX, Ticket } from 'lucide-react'
import { useEffect, useState } from 'react'
import { Link, useLocation, useNavigate, useParams } from 'react-router'
import EmptyState from '../components/EmptyState'
import { EventBanner } from '../components/EventCard'
import PageLoader from '../components/Loading'
import { useAuth } from '../context/AuthContext'
import api from '../lib/api'
import { formatDateTime, formatRupiah } from '../lib/format'

const MAX_PER_TYPE = 10 // sama dengan validasi max:10 di CheckoutRequest

export default function EventDetail() {
  const { slug } = useParams() // ambil :slug dari URL /events/:slug
  const { user } = useAuth()
  const navigate = useNavigate()
  const location = useLocation()

  const [event, setEvent] = useState(null)
  const [loading, setLoading] = useState(true)
  const [quantities, setQuantities] = useState({}) // { ticketTypeId: qty }

  useEffect(() => {
    api
      .get(`/events/${slug}`)
      .then((res) => setEvent(res.data.data))
      .catch(() => setEvent(null))
      .finally(() => setLoading(false))
  }, [slug])

  if (loading) return <PageLoader />

  if (!event) {
    return (
      <div className="mx-auto max-w-xl px-4 py-16">
        <EmptyState
          icon={SearchX}
          title="Event tidak ditemukan"
          description="Event mungkin sudah dihapus atau belum dipublikasikan."
          action={
            <Link to="/" className="btn btn-primary">
              Kembali ke Beranda
            </Link>
          }
        />
      </div>
    )
  }

  function changeQty(ticketType, delta) {
    const max = Math.min(ticketType.remaining, MAX_PER_TYPE)
    const current = quantities[ticketType.id] ?? 0
    const next = Math.max(0, Math.min(max, current + delta))
    setQuantities({ ...quantities, [ticketType.id]: next })
  }

  // Jenis tiket yang jumlahnya > 0
  const selected = event.ticket_types
    .filter((type) => (quantities[type.id] ?? 0) > 0)
    .map((type) => ({ ticketType: type, qty: quantities[type.id] }))

  const total = selected.reduce((sum, item) => sum + item.ticketType.price * item.qty, 0)

  function handleBuy() {
    if (!user) {
      // Belum login: arahkan ke login, lalu kembali ke halaman ini
      navigate('/login', { state: { from: location } })
      return
    }
    // Kirim data pilihan tiket ke halaman Checkout lewat "state" navigasi
    navigate('/checkout', { state: { event, items: selected } })
  }

  return (
    <div className="mx-auto max-w-6xl px-4 py-8 sm:px-6">
      <Link
        to="/"
        className="mb-4 inline-flex items-center gap-1.5 text-sm text-slate-500 hover:text-indigo-600"
      >
        <ArrowLeft className="size-4" /> Kembali
      </Link>

      <div className="aspect-[21/9] overflow-hidden rounded-3xl bg-slate-100 shadow-sm">
        <EventBanner event={event} />
      </div>

      <div className="mt-8 grid gap-8 lg:grid-cols-3">
        {/* Informasi event */}
        <div className="lg:col-span-2">
          <h1 className="text-3xl font-extrabold tracking-tight text-slate-900 sm:text-4xl">
            {event.title}
          </h1>

          <div className="mt-6 grid gap-4 sm:grid-cols-2">
            <div className="card flex items-start gap-3 p-4">
              <span className="rounded-xl bg-indigo-50 p-2.5 text-indigo-600">
                <CalendarDays className="size-5" />
              </span>
              <div>
                <p className="text-xs font-medium text-slate-500">Tanggal & Waktu</p>
                <p className="text-sm font-semibold text-slate-900">
                  {formatDateTime(event.start_at)}
                </p>
              </div>
            </div>
            <div className="card flex items-start gap-3 p-4">
              <span className="rounded-xl bg-indigo-50 p-2.5 text-indigo-600">
                <MapPin className="size-5" />
              </span>
              <div>
                <p className="text-xs font-medium text-slate-500">Lokasi</p>
                <p className="text-sm font-semibold text-slate-900">{event.venue}</p>
              </div>
            </div>
          </div>

          <h2 className="mt-8 text-lg font-bold text-slate-900">Tentang Event</h2>
          {/* whitespace-pre-line: baris baru (\n) di deskripsi tetap tampil */}
          <p className="mt-2 leading-relaxed whitespace-pre-line text-slate-600">
            {event.description}
          </p>
        </div>

        {/* Pilih tiket */}
        <aside>
          <div className="card sticky top-24 p-5">
            <h2 className="flex items-center gap-2 text-lg font-bold text-slate-900">
              <Ticket className="size-5 text-indigo-600" /> Pilih Tiket
            </h2>

            <div className="mt-4 space-y-3">
              {event.ticket_types.length === 0 && (
                <p className="text-sm text-slate-500">Tiket belum tersedia.</p>
              )}

              {event.ticket_types.map((type) => {
                const qty = quantities[type.id] ?? 0
                const soldOut = type.remaining === 0

                return (
                  <div
                    key={type.id}
                    className={`rounded-xl border p-4 transition ${
                      qty > 0 ? 'border-indigo-500 bg-indigo-50/50' : 'border-slate-200'
                    } ${soldOut ? 'opacity-60' : ''}`}
                  >
                    <div className="flex items-start justify-between gap-2">
                      <div>
                        <p className="font-semibold text-slate-900">{type.name}</p>
                        <p className="text-sm font-medium text-indigo-600">
                          {formatRupiah(type.price)}
                        </p>
                      </div>
                      <span
                        className={`text-xs font-medium ${
                          soldOut
                            ? 'text-rose-600'
                            : type.remaining <= 10
                              ? 'text-amber-600'
                              : 'text-slate-500'
                        }`}
                      >
                        {soldOut ? 'Habis' : `Sisa ${type.remaining}`}
                      </span>
                    </div>

                    {!soldOut && (
                      <div className="mt-3 flex items-center justify-end gap-3">
                        <button
                          type="button"
                          onClick={() => changeQty(type, -1)}
                          disabled={qty === 0}
                          className="btn btn-secondary size-8 rounded-lg p-0"
                        >
                          <Minus className="size-4" />
                        </button>
                        <span className="w-6 text-center font-semibold tabular-nums">{qty}</span>
                        <button
                          type="button"
                          onClick={() => changeQty(type, 1)}
                          disabled={qty >= Math.min(type.remaining, MAX_PER_TYPE)}
                          className="btn btn-secondary size-8 rounded-lg p-0"
                        >
                          <Plus className="size-4" />
                        </button>
                      </div>
                    )}
                  </div>
                )
              })}
            </div>

            <div className="mt-5 flex items-center justify-between border-t border-slate-100 pt-4">
              <span className="text-sm text-slate-500">Total</span>
              <span className="text-xl font-bold text-slate-900">{formatRupiah(total)}</span>
            </div>

            <button
              onClick={handleBuy}
              disabled={selected.length === 0}
              className="btn btn-primary mt-4 w-full py-3"
            >
              {user ? 'Beli Tiket' : 'Masuk untuk Membeli'}
            </button>
          </div>
        </aside>
      </div>
    </div>
  )
}
```

📄 `frontend/src/pages/Login.jsx`

```jsx
import { useState } from 'react'
import { Link, Navigate, useLocation, useNavigate } from 'react-router'
import Alert from '../components/Alert'
import AuthCard from '../components/AuthCard'
import { Spinner } from '../components/Loading'
import { useAuth } from '../context/AuthContext'
import { getErrorMessage, getFieldErrors } from '../lib/api'

// Akun hasil seeder, memudahkan demo di kelas
const demoAccounts = [
  { label: 'Admin', email: 'admin@tiket.test' },
  { label: 'Customer', email: 'budi@tiket.test' },
]

export default function Login() {
  const { user, login } = useAuth()
  const navigate = useNavigate()
  const location = useLocation()

  const [form, setForm] = useState({ email: '', password: '' })
  const [errors, setErrors] = useState({})
  const [message, setMessage] = useState('')
  const [submitting, setSubmitting] = useState(false)

  // Tujuan setelah login: halaman asal (jika ada), admin ke dashboard
  const from = location.state?.from?.pathname
  const destination = (account) => from || (account.role === 'admin' ? '/admin' : '/')

  // Sudah login? Tidak perlu melihat halaman login lagi
  if (user) return <Navigate to={destination(user)} replace />

  function handleChange(e) {
    setForm({ ...form, [e.target.name]: e.target.value })
  }

  async function handleSubmit(e) {
    e.preventDefault()
    setSubmitting(true)
    setErrors({})
    setMessage('')

    try {
      const loggedIn = await login(form.email, form.password)
      navigate(destination(loggedIn), { replace: true })
    } catch (error) {
      setErrors(getFieldErrors(error))
      setMessage(getErrorMessage(error))
    } finally {
      setSubmitting(false)
    }
  }

  return (
    <AuthCard
      title="Selamat datang kembali"
      subtitle="Masuk untuk membeli dan melihat tiket Anda."
      footer={
        <>
          Belum punya akun?{' '}
          <Link to="/register" className="font-semibold text-indigo-600 hover:text-indigo-700">
            Daftar sekarang
          </Link>
        </>
      }
    >
      <form onSubmit={handleSubmit} className="space-y-4">
        {message && <Alert type="error">{message}</Alert>}

        <div>
          <label htmlFor="email" className="label">
            Email
          </label>
          <input
            id="email"
            name="email"
            type="email"
            value={form.email}
            onChange={handleChange}
            className={`input ${errors.email ? 'input-error' : ''}`}
            placeholder="nama@email.com"
            required
          />
        </div>

        <div>
          <label htmlFor="password" className="label">
            Password
          </label>
          <input
            id="password"
            name="password"
            type="password"
            value={form.password}
            onChange={handleChange}
            className="input"
            placeholder="••••••••"
            required
          />
        </div>

        <button type="submit" disabled={submitting} className="btn btn-primary w-full py-3">
          {submitting && <Spinner />} Masuk
        </button>
      </form>

      {/* Akun demo: klik untuk mengisi form otomatis */}
      <div className="mt-6 rounded-xl bg-slate-50 p-4">
        <p className="text-xs font-semibold text-slate-500">Akun demo (password: password)</p>
        <div className="mt-2 flex flex-wrap gap-2">
          {demoAccounts.map((account) => (
            <button
              key={account.email}
              type="button"
              onClick={() => setForm({ email: account.email, password: 'password' })}
              className="rounded-lg bg-white px-3 py-1.5 text-xs font-medium text-slate-700 ring-1 ring-slate-200 hover:ring-indigo-300"
            >
              {account.label}: {account.email}
            </button>
          ))}
        </div>
      </div>
    </AuthCard>
  )
}
```

📄 `frontend/src/pages/Register.jsx`

```jsx
import { useState } from 'react'
import { Link, Navigate, useNavigate } from 'react-router'
import AuthCard from '../components/AuthCard'
import { Spinner } from '../components/Loading'
import { useAuth } from '../context/AuthContext'
import { getFieldErrors } from '../lib/api'

// Satu input + pesan error di bawahnya
function Field({ label, name, type = 'text', value, onChange, error, placeholder }) {
  return (
    <div>
      <label htmlFor={name} className="label">
        {label}
      </label>
      <input
        id={name}
        name={name}
        type={type}
        value={value}
        onChange={onChange}
        placeholder={placeholder}
        className={`input ${error ? 'input-error' : ''}`}
      />
      {error && <p className="mt-1.5 text-xs text-rose-600">{error[0]}</p>}
    </div>
  )
}

export default function Register() {
  const { user, register } = useAuth()
  const navigate = useNavigate()

  const [form, setForm] = useState({
    name: '',
    email: '',
    password: '',
    password_confirmation: '',
  })
  const [errors, setErrors] = useState({})
  const [submitting, setSubmitting] = useState(false)

  if (user) return <Navigate to="/" replace />

  function handleChange(e) {
    setForm({ ...form, [e.target.name]: e.target.value })
  }

  async function handleSubmit(e) {
    e.preventDefault()
    setSubmitting(true)
    setErrors({})

    try {
      await register(form)
      navigate('/', { replace: true })
    } catch (error) {
      setErrors(getFieldErrors(error)) // error validasi dari Laravel (422)
    } finally {
      setSubmitting(false)
    }
  }

  return (
    <AuthCard
      title="Buat akun baru"
      subtitle="Daftar gratis dan mulai pesan tiket event favoritmu."
      footer={
        <>
          Sudah punya akun?{' '}
          <Link to="/login" className="font-semibold text-indigo-600 hover:text-indigo-700">
            Masuk
          </Link>
        </>
      }
    >
      <form onSubmit={handleSubmit} className="space-y-4">
        <Field
          label="Nama lengkap"
          name="name"
          value={form.name}
          onChange={handleChange}
          error={errors.name}
          placeholder="Budi Santoso"
        />
        <Field
          label="Email"
          name="email"
          type="email"
          value={form.email}
          onChange={handleChange}
          error={errors.email}
          placeholder="nama@email.com"
        />
        <Field
          label="Password"
          name="password"
          type="password"
          value={form.password}
          onChange={handleChange}
          error={errors.password}
          placeholder="Minimal 8 karakter"
        />
        <Field
          label="Ulangi password"
          name="password_confirmation"
          type="password"
          value={form.password_confirmation}
          onChange={handleChange}
          error={errors.password_confirmation}
          placeholder="Ketik ulang password"
        />

        <button type="submit" disabled={submitting} className="btn btn-primary w-full py-3">
          {submitting && <Spinner />} Daftar
        </button>
      </form>
    </AuthCard>
  )
}
```

📄 `frontend/src/pages/NotFound.jsx`

```jsx
import { Compass } from 'lucide-react'
import { Link } from 'react-router'
import EmptyState from '../components/EmptyState'

export default function NotFound() {
  return (
    <div className="mx-auto max-w-xl px-4 py-16">
      <EmptyState
        icon={Compass}
        title="Halaman tidak ditemukan"
        description="Alamat yang Anda buka tidak tersedia."
        action={
          <Link to="/" className="btn btn-primary">
            Kembali ke Beranda
          </Link>
        }
      />
    </div>
  )
}
```

💡 **Penjelasan:**
- **`useEffect` + axios**: ambil data saat komponen tampil. Dependency `[search]` atau `[slug]` membuat data diambil ulang saat nilainya berubah.
- **`useSearchParams`** menyimpan kata kunci pencarian di URL (`/?search=musik`), sehingga hasil pencarian bisa di-refresh atau dibagikan.
- **Skeleton loading** (kotak abu-abu berkedip) terasa lebih halus daripada spinner untuk daftar kartu.
- Di Detail Event, pilihan tiket dikirim ke halaman Checkout lewat `navigate('/checkout', { state })`. Halaman Checkout dibuat di P6.
- Jika belum login, tombol beli mengarahkan ke login dengan menyimpan halaman asal (`state.from`), lalu kembali setelah login.

### 3.7 Entry point & routing (versi P3)

📄 `frontend/src/main.jsx`

```jsx
import { StrictMode } from 'react'
import { createRoot } from 'react-dom/client'
import { BrowserRouter } from 'react-router'
import App from './App.jsx'
import { AuthProvider } from './context/AuthContext.jsx'
import './index.css'

createRoot(document.getElementById('root')).render(
  <StrictMode>
    {/* BrowserRouter: mengaktifkan routing berbasis URL */}
    <BrowserRouter>
      {/* AuthProvider: data user login bisa diakses dari komponen mana pun */}
      <AuthProvider>
        <App />
      </AuthProvider>
    </BrowserRouter>
  </StrictMode>,
)
```

📄 `frontend/src/App.jsx`

```jsx
import { Route, Routes } from 'react-router'
import MainLayout from './layouts/MainLayout'
import EventDetail from './pages/EventDetail'
import Home from './pages/Home'
import Login from './pages/Login'
import NotFound from './pages/NotFound'
import Register from './pages/Register'

export default function App() {
  return (
    <Routes>
      {/* Halaman dengan Navbar */}
      <Route element={<MainLayout />}>
        <Route path="/" element={<Home />} />
        <Route path="/events/:slug" element={<EventDetail />} />
        <Route path="/login" element={<Login />} />
        <Route path="/register" element={<Register />} />
        <Route path="*" element={<NotFound />} />
      </Route>
    </Routes>
  )
}
```

Jalankan (pastikan `php artisan serve` juga berjalan):

```bash
npm run dev
```

Buka <http://localhost:5173>.

![Detail event](docs/screenshots/event-detail.png)

### 🧑‍🏫 Catatan Mengajar P3

- Jika waktu tidak cukup, bagian **3.4 AuthContext + Login/Register** boleh dipindah ke awal P4.
- Tunjukkan tab **Network** di DevTools: request ke `/api/events`, header `Authorization`, dan isi response.
- Di mode development, React `StrictMode` menjalankan `useEffect` **dua kali**, jadi request terlihat dobel.
  Itu normal dan tidak terjadi di build produksi. Namun, jika respons dipakai untuk mengisi **form**, respons yang
  datang belakangan bisa menimpa isian pengguna. Cara mengatasinya ada di `EventForm` (P4).
- Error CORS biasanya berarti server Laravel mati atau `VITE_API_URL` salah.

### ✅ Checkpoint P3

- [ ] Home menampilkan 4 event published, pencarian berfungsi
- [ ] Detail event menampilkan jenis tiket dan sisa kuota
- [ ] Register, login, logout berfungsi; navbar berubah sesuai status login

> Uji login dengan akun customer `budi@tiket.test`. Akun admin langsung diarahkan ke `/admin`, yang baru dibuat di P4,
> jadi untuk sementara tampil halaman "tidak ditemukan". Itu normal.

---

## P4 — Halaman Admin: CRUD Event & Jenis Tiket

**Tujuan:** membuat area admin dengan sidebar, CRUD event (upload banner), dan pengelolaan jenis tiket.

### 4.1 Proteksi route & layout admin

📄 `frontend/src/components/ProtectedRoute.jsx`

```jsx
import { Navigate, Outlet, useLocation } from 'react-router'
import { useAuth } from '../context/AuthContext'
import PageLoader from './Loading'

/**
 * Pembungkus route yang wajib login.
 * <Route element={<ProtectedRoute />}>             -> wajib login
 * <Route element={<ProtectedRoute role="admin" />}> -> wajib login sebagai admin
 */
export default function ProtectedRoute({ role }) {
  const { user, loading } = useAuth()
  const location = useLocation()

  if (loading) return <PageLoader />

  if (!user) {
    // Simpan halaman asal agar setelah login bisa kembali ke sini
    return <Navigate to="/login" replace state={{ from: location }} />
  }

  if (role && user.role !== role) {
    return <Navigate to="/" replace />
  }

  // Outlet = tempat halaman anak (child route) ditampilkan
  return <Outlet />
}
```

📄 `frontend/src/layouts/AdminLayout.jsx`

```jsx
import {
  CalendarDays,
  ExternalLink,
  LayoutDashboard,
  LogOut,
  Receipt,
  ScanLine,
  Tags,
} from 'lucide-react'
import { Link, NavLink, Outlet, useNavigate } from 'react-router'
import { Logo } from '../components/Navbar'
import { useAuth } from '../context/AuthContext'

const menu = [
  { to: '/admin', label: 'Dashboard', icon: LayoutDashboard, end: true },
  { to: '/admin/events', label: 'Event', icon: CalendarDays },
  { to: '/admin/ticket-types', label: 'Jenis Tiket', icon: Tags },
  { to: '/admin/orders', label: 'Transaksi', icon: Receipt },
  { to: '/admin/scanner', label: 'Scan Check-in', icon: ScanLine },
]

const linkClass = ({ isActive }) =>
  `flex shrink-0 items-center gap-3 rounded-xl px-3 py-2.5 text-sm font-medium transition ${
    isActive
      ? 'bg-indigo-600 text-white shadow-sm shadow-indigo-200'
      : 'text-slate-600 hover:bg-slate-100 hover:text-slate-900'
  }`

export default function AdminLayout() {
  const { user, logout } = useAuth()
  const navigate = useNavigate()

  async function handleLogout() {
    await logout()
    navigate('/login')
  }

  return (
    <div className="min-h-screen lg:flex">
      {/* Sidebar (desktop) / menu atas (mobile) */}
      <aside className="border-b border-slate-200 bg-white lg:fixed lg:inset-y-0 lg:flex lg:w-64 lg:flex-col lg:border-r lg:border-b-0">
        <div className="flex h-16 items-center justify-between px-5">
          <Logo />
          <div className="flex items-center gap-2">
            <span className="rounded-md bg-slate-100 px-2 py-0.5 text-xs font-semibold text-slate-600">
              Admin
            </span>
            {/* Tombol keluar khusus layar kecil */}
            <button onClick={handleLogout} className="btn btn-ghost px-2 lg:hidden" title="Keluar">
              <LogOut className="size-4" />
            </button>
          </div>
        </div>

        <nav className="flex gap-1 overflow-x-auto px-3 pb-3 lg:flex-1 lg:flex-col lg:pt-4">
          {menu.map(({ to, label, icon: Icon, end }) => (
            <NavLink key={to} to={to} end={end} className={linkClass}>
              <Icon className="size-5" />
              {label}
            </NavLink>
          ))}
        </nav>

        <div className="hidden border-t border-slate-200 p-4 lg:block">
          <Link to="/" className="btn btn-ghost mb-2 w-full justify-start px-3">
            <ExternalLink className="size-4" /> Lihat Website
          </Link>
          <div className="flex items-center gap-3 rounded-xl bg-slate-50 p-3">
            <span className="flex size-9 items-center justify-center rounded-full bg-indigo-600 text-sm font-bold text-white">
              {user.name.charAt(0).toUpperCase()}
            </span>
            <div className="min-w-0 flex-1">
              <p className="truncate text-sm font-semibold text-slate-900">{user.name}</p>
              <p className="truncate text-xs text-slate-500">{user.email}</p>
            </div>
            <button
              onClick={handleLogout}
              className="text-slate-400 hover:text-rose-600"
              title="Keluar"
            >
              <LogOut className="size-4" />
            </button>
          </div>
        </div>
      </aside>

      <main className="flex-1 lg:pl-64">
        <div className="mx-auto max-w-6xl px-4 py-8 sm:px-6 lg:px-8">
          <Outlet />
        </div>
      </main>
    </div>
  )
}
```

💡 **Penjelasan:** `ProtectedRoute` dipakai sebagai **layout route**. Semua route di dalamnya otomatis wajib login.
Jika diberi `role="admin"`, customer akan dikembalikan ke beranda. Ingat bahwa proteksi di frontend hanya untuk
kenyamanan; keamanan sebenarnya tetap di backend (middleware `role:admin`).

### 4.2 Halaman kelola event

📄 `frontend/src/pages/admin/Events.jsx`

```jsx
import { CalendarDays, Pencil, Plus, Tags, Trash2 } from 'lucide-react'
import { useEffect, useState } from 'react'
import { Link } from 'react-router'
import Alert from '../../components/Alert'
import EmptyState from '../../components/EmptyState'
import { EventBanner } from '../../components/EventCard'
import PageLoader from '../../components/Loading'
import PageHeader from '../../components/PageHeader'
import StatusBadge from '../../components/StatusBadge'
import api, { getErrorMessage } from '../../lib/api'
import { formatShortDateTime } from '../../lib/format'

export default function Events() {
  const [events, setEvents] = useState([])
  const [loading, setLoading] = useState(true)
  const [message, setMessage] = useState({ type: 'success', text: '' })

  function loadEvents() {
    return api
      .get('/admin/events')
      .then((res) => setEvents(res.data.data))
      .finally(() => setLoading(false))
  }

  useEffect(() => {
    loadEvents()
  }, [])

  async function handleDelete(event) {
    if (!confirm(`Hapus event "${event.title}"?`)) return

    try {
      const res = await api.delete(`/admin/events/${event.id}`)
      setMessage({ type: 'success', text: res.data.message })
      loadEvents()
    } catch (error) {
      // mis. event sudah punya transaksi -> 422
      setMessage({ type: 'error', text: getErrorMessage(error) })
    }
  }

  if (loading) return <PageLoader />

  return (
    <>
      <PageHeader
        title="Kelola Event"
        description="Tambah, ubah, dan atur status tayang event."
        action={
          <Link to="/admin/events/new" className="btn btn-primary">
            <Plus className="size-4" /> Tambah Event
          </Link>
        }
      />

      {message.text && (
        <div className="mb-4">
          <Alert type={message.type}>{message.text}</Alert>
        </div>
      )}

      {events.length === 0 ? (
        <EmptyState
          icon={CalendarDays}
          title="Belum ada event"
          description="Mulai dengan menambahkan event pertama."
        />
      ) : (
        <div className="card overflow-x-auto">
          <table className="w-full text-left text-sm">
            <thead className="border-b border-slate-200 bg-slate-50 text-xs font-semibold text-slate-500 uppercase">
              <tr>
                <th className="px-5 py-3">Event</th>
                <th className="px-5 py-3">Tanggal</th>
                <th className="px-5 py-3">Status</th>
                <th className="px-5 py-3 text-right">Terjual</th>
                <th className="px-5 py-3 text-right">Aksi</th>
              </tr>
            </thead>
            <tbody className="divide-y divide-slate-100">
              {events.map((event) => (
                <tr key={event.id} className="hover:bg-slate-50/60">
                  <td className="px-5 py-3">
                    <div className="flex items-center gap-3">
                      <div className="h-10 w-16 shrink-0 overflow-hidden rounded-lg bg-slate-100">
                        <EventBanner event={event} />
                      </div>
                      <div className="min-w-0">
                        <p className="truncate font-medium text-slate-900">{event.title}</p>
                        <p className="truncate text-xs text-slate-500">{event.venue}</p>
                      </div>
                    </div>
                  </td>
                  <td className="px-5 py-3 whitespace-nowrap text-slate-600">
                    {formatShortDateTime(event.start_at)}
                  </td>
                  <td className="px-5 py-3">
                    <StatusBadge status={event.status} />
                  </td>
                  <td className="px-5 py-3 text-right whitespace-nowrap text-slate-600 tabular-nums">
                    {event.tickets_sold} / {event.tickets_quota}
                  </td>
                  <td className="px-5 py-3">
                    <div className="flex justify-end gap-1">
                      <Link
                        to={`/admin/ticket-types?event_id=${event.id}`}
                        className="btn btn-ghost px-2.5 py-2"
                        title="Jenis tiket"
                      >
                        <Tags className="size-4" />
                      </Link>
                      <Link
                        to={`/admin/events/${event.id}/edit`}
                        className="btn btn-ghost px-2.5 py-2"
                        title="Ubah"
                      >
                        <Pencil className="size-4" />
                      </Link>
                      <button
                        onClick={() => handleDelete(event)}
                        className="btn btn-ghost px-2.5 py-2 text-rose-600 hover:bg-rose-50 hover:text-rose-700"
                        title="Hapus"
                      >
                        <Trash2 className="size-4" />
                      </button>
                    </div>
                  </td>
                </tr>
              ))}
            </tbody>
          </table>
        </div>
      )}
    </>
  )
}
```

📄 `frontend/src/pages/admin/EventForm.jsx`

```jsx
import { ArrowLeft, ImagePlus } from 'lucide-react'
import { useEffect, useState } from 'react'
import { Link, useNavigate, useParams } from 'react-router'
import Alert from '../../components/Alert'
import PageLoader, { Spinner } from '../../components/Loading'
import PageHeader from '../../components/PageHeader'
import api, { getErrorMessage, getFieldErrors } from '../../lib/api'
import { toDateTimeLocal } from '../../lib/format'

// Pesan error di bawah input
function FieldError({ error }) {
  return error ? <p className="mt-1.5 text-xs text-rose-600">{error[0]}</p> : null
}

export default function EventForm() {
  const { id } = useParams() // ada id = mode edit, tidak ada = mode tambah
  const isEdit = Boolean(id)
  const navigate = useNavigate()

  const [form, setForm] = useState({
    title: '',
    venue: '',
    start_at: '',
    status: 'draft',
    description: '',
  })
  const [bannerFile, setBannerFile] = useState(null)
  const [preview, setPreview] = useState(null)
  const [errors, setErrors] = useState({})
  const [message, setMessage] = useState('')
  const [loading, setLoading] = useState(isEdit)
  const [saving, setSaving] = useState(false)

  // Mode edit: isi form dengan data event yang sudah ada
  useEffect(() => {
    if (!isEdit) return
    // Abaikan respons yang datang terlambat (mis. effect dijalankan dua kali oleh
    // StrictMode, atau pindah ke event lain). Tanpa ini, respons lama bisa menimpa
    // isian form yang sudah diubah admin.
    let active = true

    api
      .get(`/admin/events/${id}`)
      .then((res) => {
        if (!active) return
        const event = res.data.data
        setForm({
          title: event.title,
          venue: event.venue,
          start_at: toDateTimeLocal(event.start_at),
          status: event.status,
          description: event.description,
        })
        setPreview(event.banner_url)
      })
      .finally(() => active && setLoading(false))

    return () => {
      active = false // cleanup: respons dari request ini tidak dipakai lagi
    }
  }, [id, isEdit])

  function handleChange(e) {
    setForm({ ...form, [e.target.name]: e.target.value })
  }

  function handleFile(e) {
    const file = e.target.files[0]
    if (!file) return
    setBannerFile(file)
    setPreview(URL.createObjectURL(file)) // pratinjau gambar sebelum di-upload
  }

  async function handleSubmit(e) {
    e.preventDefault()
    setSaving(true)
    setErrors({})
    setMessage('')

    // Upload file wajib memakai FormData (multipart/form-data), bukan JSON
    const data = new FormData()
    Object.entries(form).forEach(([key, value]) => data.append(key, value))
    if (bannerFile) data.append('banner', bannerFile)

    try {
      if (isEdit) {
        // PHP tidak bisa membaca file dari request PUT,
        // jadi kirim POST + _method=PUT (method spoofing Laravel)
        data.append('_method', 'PUT')
        await api.post(`/admin/events/${id}`, data)
        navigate('/admin/events')
      } else {
        const res = await api.post('/admin/events', data)
        // Event baru belum punya tiket: langsung arahkan ke halaman jenis tiket
        navigate(`/admin/ticket-types?event_id=${res.data.data.id}`)
      }
    } catch (error) {
      const fieldErrors = getFieldErrors(error)
      setErrors(fieldErrors)
      // Pesan umum hanya ditampilkan jika bukan error validasi per field
      if (Object.keys(fieldErrors).length === 0) setMessage(getErrorMessage(error))
    } finally {
      setSaving(false)
    }
  }

  if (loading) return <PageLoader />

  return (
    <>
      <Link
        to="/admin/events"
        className="mb-4 inline-flex items-center gap-1.5 text-sm text-slate-500 hover:text-indigo-600"
      >
        <ArrowLeft className="size-4" /> Kembali ke daftar event
      </Link>

      <PageHeader
        title={isEdit ? 'Ubah Event' : 'Tambah Event'}
        description="Event berstatus Draft tidak tampil di halaman publik."
      />

      <form onSubmit={handleSubmit} className="grid gap-6 lg:grid-cols-3">
        <div className="card space-y-5 p-6 lg:col-span-2">
          {message && <Alert type="error">{message}</Alert>}

          <div>
            <label htmlFor="title" className="label">
              Judul event
            </label>
            <input
              id="title"
              name="title"
              value={form.title}
              onChange={handleChange}
              className={`input ${errors.title ? 'input-error' : ''}`}
              placeholder="Contoh: Jakarta Music Festival 2026"
            />
            <FieldError error={errors.title} />
          </div>

          <div className="grid gap-5 sm:grid-cols-2">
            <div>
              <label htmlFor="venue" className="label">
                Lokasi
              </label>
              <input
                id="venue"
                name="venue"
                value={form.venue}
                onChange={handleChange}
                className={`input ${errors.venue ? 'input-error' : ''}`}
                placeholder="Nama gedung, kota"
              />
              <FieldError error={errors.venue} />
            </div>
            <div>
              <label htmlFor="start_at" className="label">
                Waktu mulai
              </label>
              <input
                id="start_at"
                name="start_at"
                type="datetime-local"
                value={form.start_at}
                onChange={handleChange}
                className={`input ${errors.start_at ? 'input-error' : ''}`}
              />
              <FieldError error={errors.start_at} />
            </div>
          </div>

          <div>
            <label htmlFor="description" className="label">
              Deskripsi
            </label>
            <textarea
              id="description"
              name="description"
              rows={6}
              value={form.description}
              onChange={handleChange}
              className={`input ${errors.description ? 'input-error' : ''}`}
              placeholder="Ceritakan tentang event ini..."
            />
            <FieldError error={errors.description} />
          </div>
        </div>

        <div className="space-y-6">
          <div className="card p-6">
            <label className="label">Banner</label>
            {/* Label membungkus input file agar area gambar bisa diklik */}
            <label className="group relative flex aspect-[2/1] cursor-pointer items-center justify-center overflow-hidden rounded-xl border-2 border-dashed border-slate-300 bg-slate-50 hover:border-indigo-400">
              {preview ? (
                <img src={preview} alt="Pratinjau banner" className="h-full w-full object-cover" />
              ) : (
                <div className="text-center text-slate-500">
                  <ImagePlus className="mx-auto size-8" />
                  <p className="mt-1 text-xs">Klik untuk memilih gambar</p>
                </div>
              )}
              <input type="file" accept="image/*" onChange={handleFile} className="hidden" />
            </label>
            <p className="mt-2 text-xs text-slate-500">JPG/PNG, maksimal 2 MB.</p>
            <FieldError error={errors.banner} />
          </div>

          <div className="card p-6">
            <label htmlFor="status" className="label">
              Status
            </label>
            <select
              id="status"
              name="status"
              value={form.status}
              onChange={handleChange}
              className="input"
            >
              <option value="draft">Draft (disembunyikan)</option>
              <option value="published">Tayang (tampil di publik)</option>
            </select>

            <button type="submit" disabled={saving} className="btn btn-primary mt-6 w-full py-3">
              {saving && <Spinner />}
              {isEdit ? 'Simpan Perubahan' : 'Simpan & Atur Tiket'}
            </button>
          </div>
        </div>
      </form>
    </>
  )
}
```

💡 **Penjelasan:**
- Satu komponen `EventForm` dipakai untuk **tambah** dan **ubah**. Bedanya dideteksi dari ada tidaknya `:id` di URL.
- Upload file memakai **`FormData`**, bukan JSON. Axios otomatis mengirim `multipart/form-data`.
- `URL.createObjectURL(file)` membuat pratinjau gambar sebelum di-upload.
- `<input type="datetime-local">` butuh format `YYYY-MM-DDTHH:mm`, makanya ada helper `toDateTimeLocal()`.
- Flag `active` + fungsi cleanup di `useEffect` membuat respons yang datang terlambat **diabaikan**. Tanpa ini,
  StrictMode memicu dua request, respons kedua menimpa status yang baru dipilih admin, dan perubahan tidak tersimpan.
  Bug ini ditemukan oleh smoke test Playwright (P10).

### 4.3 Halaman jenis tiket

📄 `frontend/src/pages/admin/TicketTypes.jsx`

```jsx
import { Pencil, Plus, Tags, Trash2 } from 'lucide-react'
import { useEffect, useState } from 'react'
import { useSearchParams } from 'react-router'
import Alert from '../../components/Alert'
import EmptyState from '../../components/EmptyState'
import { Spinner } from '../../components/Loading'
import PageHeader from '../../components/PageHeader'
import api, { getErrorMessage, getFieldErrors } from '../../lib/api'
import { formatRupiah } from '../../lib/format'

const emptyForm = { name: '', price: '', quota: '' }

export default function TicketTypes() {
  const [events, setEvents] = useState([])
  const [ticketTypes, setTicketTypes] = useState([])
  const [form, setForm] = useState(emptyForm)
  const [editing, setEditing] = useState(null) // jenis tiket yang sedang diubah
  const [errors, setErrors] = useState({})
  const [message, setMessage] = useState({ type: 'success', text: '' })
  const [saving, setSaving] = useState(false)

  // Event yang dipilih disimpan di URL: /admin/ticket-types?event_id=1
  const [searchParams, setSearchParams] = useSearchParams()
  const selectedId = searchParams.get('event_id') || String(events[0]?.id ?? '')

  // Daftar event untuk dropdown
  useEffect(() => {
    api.get('/admin/events').then((res) => setEvents(res.data.data))
  }, [])

  function loadTicketTypes(eventId) {
    api
      .get('/admin/ticket-types', { params: { event_id: eventId } })
      .then((res) => setTicketTypes(res.data.data))
  }

  // Muat ulang jenis tiket setiap kali event yang dipilih berubah
  useEffect(() => {
    if (selectedId) loadTicketTypes(selectedId)
  }, [selectedId])

  function resetForm() {
    setForm(emptyForm)
    setEditing(null)
    setErrors({})
  }

  function handleSelectEvent(e) {
    setSearchParams({ event_id: e.target.value })
    resetForm()
    setMessage({ type: 'success', text: '' })
  }

  function handleEdit(ticketType) {
    setEditing(ticketType)
    setForm({ name: ticketType.name, price: ticketType.price, quota: ticketType.quota })
    setErrors({})
  }

  async function handleSubmit(e) {
    e.preventDefault()
    setSaving(true)
    setErrors({})

    try {
      if (editing) {
        await api.put(`/admin/ticket-types/${editing.id}`, form)
        setMessage({ type: 'success', text: 'Jenis tiket berhasil diubah.' })
      } else {
        await api.post('/admin/ticket-types', { ...form, event_id: selectedId })
        setMessage({ type: 'success', text: 'Jenis tiket berhasil ditambahkan.' })
      }
      resetForm()
      loadTicketTypes(selectedId)
    } catch (error) {
      setErrors(getFieldErrors(error))
    } finally {
      setSaving(false)
    }
  }

  async function handleDelete(ticketType) {
    if (!confirm(`Hapus jenis tiket "${ticketType.name}"?`)) return

    try {
      const res = await api.delete(`/admin/ticket-types/${ticketType.id}`)
      setMessage({ type: 'success', text: res.data.message })
      loadTicketTypes(selectedId)
    } catch (error) {
      setMessage({ type: 'error', text: getErrorMessage(error) })
    }
  }

  return (
    <>
      <PageHeader
        title="Jenis Tiket"
        description="Atur kategori tiket, harga, dan kuota untuk setiap event."
      />

      <div className="card mb-6 p-5">
        <label htmlFor="event" className="label">
          Pilih event
        </label>
        <select
          id="event"
          value={selectedId}
          onChange={handleSelectEvent}
          className="input max-w-lg"
        >
          {events.map((event) => (
            <option key={event.id} value={event.id}>
              {event.title} {event.status === 'draft' ? '(Draft)' : ''}
            </option>
          ))}
        </select>
      </div>

      {message.text && (
        <div className="mb-4">
          <Alert type={message.type}>{message.text}</Alert>
        </div>
      )}

      <div className="grid gap-6 lg:grid-cols-3">
        {/* Form tambah / ubah */}
        <form onSubmit={handleSubmit} className="card h-fit space-y-4 p-5">
          <h2 className="font-semibold text-slate-900">
            {editing ? `Ubah "${editing.name}"` : 'Tambah jenis tiket'}
          </h2>

          <div>
            <label htmlFor="name" className="label">
              Nama
            </label>
            <input
              id="name"
              value={form.name}
              onChange={(e) => setForm({ ...form, name: e.target.value })}
              className={`input ${errors.name ? 'input-error' : ''}`}
              placeholder="Reguler, VIP, Early Bird..."
            />
            {errors.name && <p className="mt-1.5 text-xs text-rose-600">{errors.name[0]}</p>}
          </div>

          <div>
            <label htmlFor="price" className="label">
              Harga (Rp)
            </label>
            <input
              id="price"
              type="number"
              min="0"
              value={form.price}
              onChange={(e) => setForm({ ...form, price: e.target.value })}
              className={`input ${errors.price ? 'input-error' : ''}`}
              placeholder="150000"
            />
            {errors.price && <p className="mt-1.5 text-xs text-rose-600">{errors.price[0]}</p>}
          </div>

          <div>
            <label htmlFor="quota" className="label">
              Kuota
            </label>
            <input
              id="quota"
              type="number"
              min="1"
              value={form.quota}
              onChange={(e) => setForm({ ...form, quota: e.target.value })}
              className={`input ${errors.quota ? 'input-error' : ''}`}
              placeholder="100"
            />
            {errors.quota && <p className="mt-1.5 text-xs text-rose-600">{errors.quota[0]}</p>}
          </div>

          <div className="flex gap-2 pt-2">
            <button
              type="submit"
              disabled={saving || !selectedId}
              className="btn btn-primary flex-1"
            >
              {saving ? <Spinner /> : <Plus className="size-4" />}
              {editing ? 'Simpan' : 'Tambah'}
            </button>
            {editing && (
              <button type="button" onClick={resetForm} className="btn btn-secondary">
                Batal
              </button>
            )}
          </div>
        </form>

        {/* Tabel jenis tiket */}
        <div className="lg:col-span-2">
          {ticketTypes.length === 0 ? (
            <EmptyState
              icon={Tags}
              title="Belum ada jenis tiket"
              description="Tambahkan jenis tiket agar event bisa dibeli."
            />
          ) : (
            <div className="card overflow-x-auto">
              <table className="w-full text-left text-sm">
                <thead className="border-b border-slate-200 bg-slate-50 text-xs font-semibold text-slate-500 uppercase">
                  <tr>
                    <th className="px-5 py-3">Nama</th>
                    <th className="px-5 py-3 text-right">Harga</th>
                    <th className="px-5 py-3 text-right">Kuota</th>
                    <th className="px-5 py-3 text-right">Terjual</th>
                    <th className="px-5 py-3 text-right">Sisa</th>
                    <th className="px-5 py-3 text-right">Aksi</th>
                  </tr>
                </thead>
                <tbody className="divide-y divide-slate-100 tabular-nums">
                  {ticketTypes.map((type) => (
                    <tr
                      key={type.id}
                      className={
                        editing?.id === type.id ? 'bg-indigo-50/60' : 'hover:bg-slate-50/60'
                      }
                    >
                      <td className="px-5 py-3 font-medium text-slate-900">{type.name}</td>
                      <td className="px-5 py-3 text-right text-slate-600">
                        {formatRupiah(type.price)}
                      </td>
                      <td className="px-5 py-3 text-right text-slate-600">{type.quota}</td>
                      <td className="px-5 py-3 text-right text-slate-600">{type.sold}</td>
                      <td className="px-5 py-3 text-right font-semibold text-slate-900">
                        {type.remaining}
                      </td>
                      <td className="px-5 py-3">
                        <div className="flex justify-end gap-1">
                          <button
                            onClick={() => handleEdit(type)}
                            className="btn btn-ghost px-2.5 py-2"
                            title="Ubah"
                          >
                            <Pencil className="size-4" />
                          </button>
                          <button
                            onClick={() => handleDelete(type)}
                            className="btn btn-ghost px-2.5 py-2 text-rose-600 hover:bg-rose-50 hover:text-rose-700"
                            title="Hapus"
                          >
                            <Trash2 className="size-4" />
                          </button>
                        </div>
                      </td>
                    </tr>
                  ))}
                </tbody>
              </table>
            </div>
          )}
        </div>
      </div>
    </>
  )
}
```

💡 **Penjelasan:** event yang dipilih disimpan di URL (`?event_id=3`), sehingga tombol "Jenis tiket" di daftar event
bisa langsung membuka event yang benar. Form yang sama dipakai untuk tambah dan ubah (`editing`).

### 4.4 Routing (versi P4)

Tambahkan import dan blok route admin di 📄 `frontend/src/App.jsx`. Karena Dashboard baru dibuat di P9,
untuk sementara `/admin` diarahkan ke daftar event:

```jsx
import { Navigate, Route, Routes } from 'react-router'
import ProtectedRoute from './components/ProtectedRoute'
import AdminLayout from './layouts/AdminLayout'
import EventForm from './pages/admin/EventForm'
import AdminEvents from './pages/admin/Events'
import TicketTypes from './pages/admin/TicketTypes'
// ... import halaman P3 tetap ada

      {/* di dalam <Routes>, setelah blok MainLayout */}
      <Route path="/admin" element={<ProtectedRoute role="admin" />}>
        <Route element={<AdminLayout />}>
          <Route index element={<Navigate to="events" replace />} />
          <Route path="events" element={<AdminEvents />} />
          <Route path="events/new" element={<EventForm />} />
          <Route path="events/:id/edit" element={<EventForm />} />
          <Route path="ticket-types" element={<TicketTypes />} />
        </Route>
      </Route>
```

![Kelola jenis tiket](docs/screenshots/admin-ticket-types.png)

### 🧑‍🏫 Catatan Mengajar P4

- Demo **method spoofing**: tunjukkan bahwa `PUT` + file gagal terbaca di Laravel, lalu perbaiki dengan `POST` + `_method=PUT`.
- Diskusi: "Kenapa tombol hapus event bisa ditolak?" (karena ada transaksi → menjaga integritas data).
- Menu Transaksi dan Scan Check-in baru aktif di P9.

### ✅ Checkpoint P4

- [ ] Login sebagai admin langsung masuk ke `/admin`
- [ ] Tambah event + banner, lalu event muncul di Home jika berstatus "Tayang"
- [ ] Tambah/ubah/hapus jenis tiket; kuota tidak bisa diturunkan di bawah jumlah terjual

---

## P5 — Checkout + Penguncian Kuota

**Tujuan:** membuat endpoint checkout yang **aman dari overselling**, yaitu tiket terjual melebihi kuota saat banyak orang membeli bersamaan.

### 5.1 Masalah race condition

Bayangkan sisa tiket Front Row tinggal **1**, lalu dua orang menekan "Bayar" di detik yang sama:

| Waktu | Request A | Request B |
|---|---|---|
| t1 | baca sisa = 1 ✅ | |
| t2 | | baca sisa = 1 ✅ |
| t3 | sold + 1 | |
| t4 | | sold + 1 → **terjual 2, padahal kuota 1** ❌ |

**Solusi:** `DB::transaction` + `lockForUpdate()`. Baris `ticket_types` dikunci, sehingga request B harus **menunggu**
sampai request A selesai, lalu membaca sisa kuota yang sudah diperbarui (0).

### 5.2 Request, Resource, Service

```bash
php artisan make:request CheckoutRequest
php artisan make:resource OrderResource
php artisan make:resource OrderItemResource
php artisan make:resource TicketResource
```

📄 `backend/app/Http/Requests/CheckoutRequest.php`

```php
<?php

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class CheckoutRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Contoh body:
     * { "items": [ { "ticket_type_id": 1, "qty": 2 }, { "ticket_type_id": 2, "qty": 1 } ] }
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'items' => ['required', 'array', 'min:1'],
            // distinct: jenis tiket yang sama tidak boleh muncul dua kali
            'items.*.ticket_type_id' => ['required', 'integer', 'distinct', 'exists:ticket_types,id'],
            'items.*.qty' => ['required', 'integer', 'min:1', 'max:10'],
        ];
    }
}
```

📄 `backend/app/Http/Resources/OrderResource.php`

```php
<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class OrderResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'order_code' => $this->order_code,
            'total' => $this->total,
            'status' => $this->status,
            // snap_token hanya berguna selama order masih menunggu pembayaran
            'snap_token' => $this->when($this->status === 'pending', $this->snap_token),
            'expires_at' => $this->expires_at,
            'paid_at' => $this->paid_at,
            'created_at' => $this->created_at,
            'user' => new UserResource($this->whenLoaded('user')),
            'items' => OrderItemResource::collection($this->whenLoaded('items')),
        ];
    }
}
```

📄 `backend/app/Http/Resources/OrderItemResource.php`

```php
<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class OrderItemResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'qty' => $this->qty,
            'price' => $this->price,
            'subtotal' => $this->subtotal(),
            'ticket_type' => new TicketTypeResource($this->whenLoaded('ticketType')),
            'tickets' => TicketResource::collection($this->whenLoaded('tickets')),
        ];
    }
}
```

📄 `backend/app/Http/Resources/TicketResource.php`

```php
<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class TicketResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'code' => $this->code,
            'checked_in_at' => $this->checked_in_at,
            // Data di bawah hanya muncul jika relasi orderItem ikut di-load,
            // yaitu di halaman "Tiket Saya" dan hasil scan check-in
            $this->mergeWhen($this->relationLoaded('orderItem'), fn () => [
                'ticket_type' => $this->orderItem->ticketType->name,
                'order_code' => $this->orderItem->order->order_code,
                'holder_name' => $this->orderItem->order->user->name,
                'event' => new EventResource($this->orderItem->ticketType->event),
            ]),
        ];
    }
}
```

> `TicketResource` dibuat sekarang karena sudah dirujuk oleh `OrderItemResource`. Datanya baru terisi setelah P7.

Buat folder `app/Services` dan file 📄 `backend/app/Services/OrderService.php` (**versi P5**):

```php
<?php

namespace App\Services;

use App\Models\Order;
use App\Models\TicketType;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Logika bisnis order: checkout, menerima notifikasi pembayaran,
 * menerbitkan tiket, dan membatalkan order.
 */
class OrderService
{
    /**
     * Buat order baru + tahan kuota tiket.
     *
     * @param  array<int, array{ticket_type_id: int, qty: int}>  $items
     */
    public function checkout(User $user, array $items): Order
    {
        return DB::transaction(function () use ($user, $items) {
            $total = 0;
            $lines = [];

            // Urutkan berdasarkan id supaya semua request mengunci baris
            // dengan urutan yang sama (menghindari deadlock)
            foreach (collect($items)->sortBy('ticket_type_id') as $item) {
                // lockForUpdate(): baris ticket_type dikunci sampai transaksi selesai.
                // Request lain yang membeli jenis tiket yang sama harus MENUNGGU,
                // sehingga tiket tidak terjual melebihi kuota (overselling).
                $ticketType = TicketType::with('event')
                    ->lockForUpdate()
                    ->findOrFail($item['ticket_type_id']);

                if ($ticketType->event->status !== 'published') {
                    throw ValidationException::withMessages([
                        'items' => "Tiket {$ticketType->name} belum dijual.",
                    ]);
                }

                if ($ticketType->remaining() < $item['qty']) {
                    throw ValidationException::withMessages([
                        'items' => "Sisa kuota tiket {$ticketType->name} tinggal {$ticketType->remaining()}.",
                    ]);
                }

                // Kuota langsung "ditahan" untuk order ini
                $ticketType->increment('sold', $item['qty']);

                $lines[] = [
                    'ticket_type_id' => $ticketType->id,
                    'qty' => $item['qty'],
                    'price' => $ticketType->price, // harga disalin saat checkout
                ];
                $total += $ticketType->price * $item['qty'];
            }

            $order = $user->orders()->create([
                'order_code' => $this->generateOrderCode(),
                'total' => $total,
                'status' => 'pending',
                'expires_at' => now()->addMinutes(30),
            ]);
            $order->items()->createMany($lines);

            return $order;
        });
    }

    private function generateOrderCode(): string
    {
        // Contoh: INV-20261014-K7Q2XM
        return 'INV-'.now()->format('Ymd').'-'.Str::upper(Str::random(6));
    }
}
```

💡 **Penjelasan:**
- **Service class** memisahkan logika bisnis dari controller, sehingga controller tetap tipis dan logika mudah dites/dipakai ulang.
- Jika terjadi exception di dalam `DB::transaction`, **semua perubahan dibatalkan (rollback)**, termasuk `sold` yang sudah bertambah.
- `ValidationException::withMessages` menghasilkan response **422** yang formatnya sama dengan validasi biasa.
- Mengunci baris dengan **urutan id yang sama** mencegah *deadlock* (A mengunci 1 lalu menunggu 2, sementara B mengunci 2 lalu menunggu 1).

### 5.3 Controller & route

```bash
php artisan make:controller CheckoutController --invokable
php artisan make:controller OrderController
```

📄 `backend/app/Http/Controllers/CheckoutController.php`

```php
<?php

namespace App\Http\Controllers;

use App\Http\Requests\CheckoutRequest;
use App\Http\Resources\OrderResource;
use App\Services\OrderService;

class CheckoutController extends Controller
{
    // POST /api/checkout
    // Controller hanya "mengantar": validasi oleh Form Request,
    // logika bisnis oleh OrderService, format response oleh API Resource.
    public function __invoke(CheckoutRequest $request, OrderService $orders)
    {
        $order = $orders->checkout($request->user(), $request->validated('items'));

        $order->load('items.ticketType.event');

        return (new OrderResource($order))->response()->setStatusCode(201);
    }
}
```

📄 `backend/app/Http/Controllers/OrderController.php`

```php
<?php

namespace App\Http\Controllers;

use App\Http\Resources\OrderResource;
use App\Models\Order;
use Illuminate\Http\Request;

// Riwayat order milik customer yang sedang login
class OrderController extends Controller
{
    // GET /api/orders
    public function index(Request $request)
    {
        $orders = $request->user()
            ->orders()
            ->with('items.ticketType.event')
            ->latest()
            ->get();

        return OrderResource::collection($orders);
    }

    // GET /api/orders/{order_code}
    public function show(Request $request, Order $order)
    {
        // Customer hanya boleh melihat order miliknya sendiri
        abort_if($order->user_id !== $request->user()->id, 404, 'Order tidak ditemukan.');

        $order->load('items.ticketType.event', 'items.tickets');

        return new OrderResource($order);
    }
}
```

Tambahkan di 📄 `backend/routes/api.php`. Baris `use` diletakkan di bagian atas file bersama `use` lainnya,
sedangkan baris route di dalam grup `auth:sanctum` (sebelum grup admin):

```php
use App\Http\Controllers\CheckoutController;
use App\Http\Controllers\OrderController;

    // Customer
    Route::post('/checkout', CheckoutController::class);
    Route::get('/orders', [OrderController::class, 'index']);
    Route::get('/orders/{order}', [OrderController::class, 'show']);
```

💡 **Penjelasan:**
- **Invokable controller** (`__invoke`) cocok untuk controller dengan satu aksi. Route cukup menulis `CheckoutController::class`.
- `OrderService $orders` di parameter method otomatis dibuatkan Laravel (**dependency injection**).
- `abort_if(... , 404)` mencegah customer melihat order milik orang lain. Kita membalas 404, bukan 403, agar tidak membocorkan bahwa order itu ada.

### 5.4 Uji di Postman

Body `POST /api/checkout` (token customer):

```json
{ "items": [ { "ticket_type_id": 7, "qty": 3 } ] }
```

| Uji | Hasil |
|---|---|
| Checkout 3 tiket Front Row (kuota 5) | 201, `sold` menjadi 3 |
| Checkout lagi 3 tiket Front Row | 422 `Sisa kuota tiket Front Row tinggal 2.` |
| `ticket_type_id` sama dua kali | 422 `Jenis tiket tidak boleh duplikat. (dan 1 kesalahan lainnya)` |
| Tiket milik event draft (id 9) | 422 `Tiket Umum belum dijual.` |

### 🧑‍🏫 Catatan Mengajar P5

- Peragakan race condition dengan dua siswa "berebut" tiket terakhir di papan tulis sebelum menunjukkan kodenya.
- Tunjukkan bahwa setelah request gagal 422, nilai `sold` di database **tidak berubah** (efek rollback).
- Pertanyaan diskusi: "Kenapa kuota ditahan saat checkout, bukan saat bayar?" (agar customer yang sedang membayar tidak kehabisan tiket).

### ✅ Checkpoint P5

- [ ] Checkout membuat order `pending` + `order_items`, dan `sold` bertambah
- [ ] Kuota tidak bisa terlampaui
- [ ] `GET /api/orders` dan `GET /api/orders/{code}` berfungsi

---

## P6 — Snap Token + Popup Pembayaran

**Tujuan:** meminta Snap token ke Midtrans, membuka popup pembayaran di React, dan membuat halaman status & riwayat order.

### 6.1 Konfigurasi Midtrans

```bash
composer require midtrans/midtrans-php
```

Tambahkan di 📄 `backend/.env` (nilai dari **Dashboard Midtrans Sandbox → Settings → Access Keys**):

```env
MIDTRANS_MERCHANT_ID=Gxxxxxxxxx
MIDTRANS_SERVER_KEY=SB-Mid-server-xxxxxxxxxxxxxxxx
MIDTRANS_CLIENT_KEY=SB-Mid-client-xxxxxxxxxxxxxxxx
MIDTRANS_IS_PRODUCTION=false
```

Di `.env.example`, tulis nama variabelnya saja dengan nilai kosong.

📄 `backend/config/midtrans.php`

```php
<?php

// Konfigurasi Midtrans. Nilai asli disimpan di .env, JANGAN ditulis di kode.
return [
    'merchant_id' => env('MIDTRANS_MERCHANT_ID'),
    'server_key' => env('MIDTRANS_SERVER_KEY'),
    'client_key' => env('MIDTRANS_CLIENT_KEY'),
    'is_production' => env('MIDTRANS_IS_PRODUCTION', false),

    // Opsional. Jika diisi, webhook transaksi dari server ini dikirim ke URL ini,
    // bukan ke Notification URL di dashboard Midtrans. Berguna agar laptop (ngrok)
    // dan VPS bisa memakai satu akun Sandbox yang sama.
    'notification_url' => env('MIDTRANS_NOTIFICATION_URL'),

    // Lama waktu pembayaran sebelum order kedaluwarsa (menit)
    'expiry_minutes' => 30,
];
```

> Setelah mengubah `.env` atau file config, jalankan `php artisan config:clear` jika nilai baru belum terbaca.
>
> `MIDTRANS_NOTIFICATION_URL` biarkan kosong selama development. Variabel ini baru dipakai saat deploy (P10, Langkah 7).

### 6.2 MidtransService

📄 `backend/app/Services/MidtransService.php`

```php
<?php

namespace App\Services;

use App\Models\Order;
use App\Models\OrderItem;
use Illuminate\Support\Str;
use Midtrans\Config;
use Midtrans\Snap;

/**
 * Semua komunikasi dengan Midtrans dikumpulkan di sini,
 * supaya controller tetap ringkas dan mudah dibaca.
 */
class MidtransService
{
    public function __construct()
    {
        Config::$serverKey = config('midtrans.server_key');
        Config::$isProduction = (bool) config('midtrans.is_production');
        Config::$isSanitized = true; // bersihkan input sebelum dikirim
        Config::$is3ds = true; // aktifkan 3D Secure untuk kartu kredit
        // Kosong = Midtrans memakai Notification URL dari dashboard
        Config::$overrideNotifUrl = config('midtrans.notification_url');
    }

    /**
     * Minta Snap token untuk sebuah order.
     * Token ini dipakai React untuk membuka popup pembayaran (window.snap.pay).
     */
    public function createSnapToken(Order $order): string
    {
        $order->loadMissing('user', 'items.ticketType.event');

        $itemDetails = $order->items->map(fn (OrderItem $item) => [
            'id' => (string) $item->ticket_type_id,
            'price' => $item->price,
            'quantity' => $item->qty,
            // Midtrans membatasi nama item maksimal 50 karakter
            'name' => Str::limit($item->ticketType->event->title.' - '.$item->ticketType->name, 47),
        ])->all();

        $params = [
            'transaction_details' => [
                'order_id' => $order->order_code, // harus unik, tidak boleh dipakai ulang
                'gross_amount' => $order->total, // harus SAMA dengan jumlah price × quantity
            ],
            'item_details' => $itemDetails,
            'customer_details' => [
                'first_name' => $order->user->name,
                'email' => $order->user->email,
            ],
            // Batas waktu pembayaran, sama dengan expires_at di tabel orders
            'expiry' => [
                'start_time' => $order->created_at->format('Y-m-d H:i:s O'),
                'unit' => 'minutes',
                'duration' => config('midtrans.expiry_minutes'),
            ],
        ];

        return Snap::getSnapToken($params);
    }

    /**
     * Pastikan notifikasi benar-benar dari Midtrans, bukan request palsu.
     * signature_key = sha512(order_id + status_code + gross_amount + server_key)
     *
     * Catatan: gross_amount dari Midtrans berupa string, mis. "150000.00".
     * Pakai apa adanya, JANGAN diubah menjadi angka.
     */
    public function isValidSignature(array $payload): bool
    {
        $expected = hash('sha512',
            ($payload['order_id'] ?? '').
            ($payload['status_code'] ?? '').
            ($payload['gross_amount'] ?? '').
            config('midtrans.server_key')
        );

        // hash_equals lebih aman daripada === untuk membandingkan hash
        return hash_equals($expected, (string) ($payload['signature_key'] ?? ''));
    }
}
```

💡 **Penjelasan parameter Snap:**
- `order_id` = `order_code`. **Tidak boleh dipakai ulang**. Jika customer ingin mencoba lagi setelah gagal, buat order baru.
- `gross_amount` **harus sama persis** dengan jumlah `price × quantity` di `item_details`. Jika tidak, Midtrans menolak dengan error 400.
- `expiry` 30 menit disamakan dengan `expires_at` di tabel orders.
- Method `isValidSignature()` dipakai di P7 untuk memverifikasi webhook.

### 6.3 Hubungkan ke OrderService

Ubah 📄 `backend/app/Services/OrderService.php`:

**a.** Tambahkan import dan constructor di dalam class:

```php
use Throwable;

class OrderService
{
    public function __construct(private MidtransService $midtrans) {}
```

**b.** Di method `checkout()`, ganti `return DB::transaction(...)` menjadi `$order = DB::transaction(...)`, lalu
tambahkan blok berikut setelah transaksi selesai:

```php
        $order = DB::transaction(function () use ($user, $items) {
            // ... isi sama seperti P5 ...
        });

        // Snap token diminta DI LUAR transaksi supaya lock database
        // tidak tertahan selama menunggu respons HTTP dari Midtrans.
        try {
            $order->update(['snap_token' => $this->midtrans->createSnapToken($order)]);
        } catch (Throwable $e) {
            report($e); // catat ke storage/logs/laravel.log

            // Gagal menghubungi Midtrans: batalkan order & kembalikan kuota
            DB::transaction(function () use ($order) {
                $order->update(['status' => 'failed']);
                $order->releaseQuota();
            });

            abort(502, 'Gagal terhubung ke Midtrans. Silakan coba lagi.');
        }

        return $order;
```

**c.** Ganti `now()->addMinutes(30)` menjadi `now()->addMinutes(config('midtrans.expiry_minutes'))`.

💡 **Penjelasan:** kenapa Snap token tidak diminta di dalam transaksi? Request HTTP ke Midtrans bisa memakan waktu 1–3 detik.
Jika dilakukan di dalam transaksi, baris `ticket_types` terkunci selama itu dan semua pembeli lain ikut menunggu.

### 6.4 Frontend: Snap, Checkout, Status, Riwayat

📄 `frontend/src/lib/midtrans.js`

```js
// Memuat script Snap Midtrans satu kali saja, lalu membuka popup pembayaran.
let snapPromise = null

function loadSnap() {
  if (window.snap) return Promise.resolve(window.snap)

  if (!snapPromise) {
    snapPromise = new Promise((resolve, reject) => {
      const script = document.createElement('script')
      script.src = import.meta.env.VITE_MIDTRANS_SNAP_URL
      // Client Key boleh berada di frontend (berbeda dengan Server Key!)
      script.setAttribute('data-client-key', import.meta.env.VITE_MIDTRANS_CLIENT_KEY)
      script.onload = () => resolve(window.snap)
      script.onerror = () => {
        snapPromise = null
        reject(new Error('Gagal memuat Midtrans Snap. Periksa koneksi internet.'))
      }
      document.body.appendChild(script)
    })
  }

  return snapPromise
}

/**
 * Buka popup pembayaran Midtrans.
 * Callback hanya untuk navigasi/UI. Status pembayaran yang SEBENARNYA
 * ditentukan oleh webhook di backend, bukan oleh callback ini.
 */
export async function payWithSnap(snapToken, callbacks = {}) {
  const snap = await loadSnap()
  // callbacks: { onSuccess, onPending, onError, onClose }, semuanya opsional.
  // Kirim apa adanya: Snap menolak callback yang bernilai undefined
  // ("onSuccess should be of type function").
  snap.pay(snapToken, callbacks)
}
```

📄 `frontend/src/pages/customer/Checkout.jsx`

```jsx
import { CalendarDays, Check, Clock, MapPin, ShieldCheck, ShoppingBag } from 'lucide-react'
import { useState } from 'react'
import { Link, useLocation, useNavigate } from 'react-router'
import Alert from '../../components/Alert'
import EmptyState from '../../components/EmptyState'
import { EventBanner } from '../../components/EventCard'
import { Spinner } from '../../components/Loading'
import { useAuth } from '../../context/AuthContext'
import api, { getErrorMessage } from '../../lib/api'
import { formatDateTime, formatRupiah } from '../../lib/format'
import { payWithSnap } from '../../lib/midtrans'

// Indikator langkah: Pilih Tiket -> Pembayaran -> E-Tiket
function Steps() {
  const steps = ['Pilih Tiket', 'Pembayaran', 'E-Tiket']
  return (
    <ol className="mb-8 flex items-center gap-2 text-sm">
      {steps.map((step, index) => (
        <li key={step} className="flex items-center gap-2">
          <span
            className={`flex size-7 items-center justify-center rounded-full text-xs font-bold ${
              index === 0
                ? 'bg-indigo-600 text-white'
                : index === 1
                  ? 'bg-indigo-100 text-indigo-700 ring-2 ring-indigo-600'
                  : 'bg-slate-200 text-slate-500'
            }`}
          >
            {index === 0 ? <Check className="size-4" /> : index + 1}
          </span>
          <span className={index === 1 ? 'font-semibold text-slate-900' : 'text-slate-500'}>
            {step}
          </span>
          {index < steps.length - 1 && <span className="mx-1 h-px w-8 bg-slate-300 sm:w-12" />}
        </li>
      ))}
    </ol>
  )
}

export default function Checkout() {
  const { state } = useLocation() // data dari halaman Detail Event
  const { user } = useAuth()
  const navigate = useNavigate()
  const [processing, setProcessing] = useState(false)
  const [error, setError] = useState('')

  // Halaman di-refresh / dibuka langsung: data pilihan tiket hilang
  if (!state?.items?.length) {
    return (
      <div className="mx-auto max-w-xl px-4 py-16">
        <EmptyState
          icon={ShoppingBag}
          title="Belum ada tiket yang dipilih"
          description="Pilih event dan jumlah tiket terlebih dahulu."
          action={
            <Link to="/" className="btn btn-primary">
              Lihat Event
            </Link>
          }
        />
      </div>
    )
  }

  const { event, items } = state
  const total = items.reduce((sum, item) => sum + item.ticketType.price * item.qty, 0)

  async function handlePay() {
    setProcessing(true)
    setError('')

    try {
      // 1. Buat order di backend (kuota dikunci, Snap token dibuat)
      const res = await api.post('/checkout', {
        items: items.map((item) => ({ ticket_type_id: item.ticketType.id, qty: item.qty })),
      })
      const order = res.data.data

      // 2. Buka popup Midtrans. Apa pun hasilnya, arahkan ke halaman status.
      //    Status final tetap ditentukan webhook di backend.
      const goToStatus = () => navigate(`/orders/${order.order_code}`, { replace: true })
      await payWithSnap(order.snap_token, {
        onSuccess: goToStatus,
        onPending: goToStatus,
        onError: goToStatus,
        onClose: goToStatus,
      })
    } catch (err) {
      setError(getErrorMessage(err)) // mis. "Sisa kuota tiket VIP tinggal 1."
      setProcessing(false)
    }
  }

  return (
    <div className="mx-auto max-w-5xl px-4 py-10 sm:px-6">
      <Steps />

      <div className="grid gap-6 lg:grid-cols-5">
        <div className="space-y-6 lg:col-span-3">
          {/* Ringkasan event */}
          <section className="card overflow-hidden">
            <div className="flex gap-4 p-5">
              <div className="size-20 shrink-0 overflow-hidden rounded-xl bg-slate-100">
                <EventBanner event={event} />
              </div>
              <div className="min-w-0">
                <h2 className="truncate text-lg font-bold text-slate-900">{event.title}</h2>
                <p className="mt-1 flex items-center gap-1.5 text-sm text-slate-500">
                  <CalendarDays className="size-4" /> {formatDateTime(event.start_at)}
                </p>
                <p className="mt-0.5 flex items-center gap-1.5 text-sm text-slate-500">
                  <MapPin className="size-4" /> {event.venue}
                </p>
              </div>
            </div>

            <div className="border-t border-slate-100 px-5 py-4">
              <h3 className="text-sm font-semibold text-slate-900">Tiket yang dipesan</h3>
              <ul className="mt-3 space-y-2">
                {items.map(({ ticketType, qty }) => (
                  <li key={ticketType.id} className="flex justify-between text-sm">
                    <span className="text-slate-600">
                      {ticketType.name}{' '}
                      <span className="text-slate-400">
                        × {qty} @ {formatRupiah(ticketType.price)}
                      </span>
                    </span>
                    <span className="font-medium text-slate-900 tabular-nums">
                      {formatRupiah(ticketType.price * qty)}
                    </span>
                  </li>
                ))}
              </ul>
            </div>
          </section>

          {/* Data pemesan */}
          <section className="card p-5">
            <h3 className="text-sm font-semibold text-slate-900">Data pemesan</h3>
            <dl className="mt-3 grid gap-3 text-sm sm:grid-cols-2">
              <div>
                <dt className="text-slate-500">Nama</dt>
                <dd className="font-medium text-slate-900">{user.name}</dd>
              </div>
              <div>
                <dt className="text-slate-500">Email</dt>
                <dd className="font-medium text-slate-900">{user.email}</dd>
              </div>
            </dl>
            <p className="mt-3 text-xs text-slate-500">
              E-tiket akan dikirim ke email di atas setelah pembayaran berhasil.
            </p>
          </section>
        </div>

        {/* Pembayaran */}
        <aside className="lg:col-span-2">
          <div className="card sticky top-24 p-5">
            <h3 className="font-semibold text-slate-900">Ringkasan pembayaran</h3>

            <div className="mt-4 flex items-center justify-between border-b border-slate-100 pb-4 text-sm">
              <span className="text-slate-500">
                {items.reduce((sum, item) => sum + item.qty, 0)} tiket
              </span>
              <span className="text-slate-900 tabular-nums">{formatRupiah(total)}</span>
            </div>
            <div className="mt-4 flex items-center justify-between">
              <span className="font-semibold text-slate-900">Total bayar</span>
              <span className="text-2xl font-bold text-indigo-600">{formatRupiah(total)}</span>
            </div>

            <div className="mt-4 flex items-start gap-2 rounded-xl bg-amber-50 p-3 text-xs text-amber-800">
              <Clock className="mt-0.5 size-4 shrink-0" />
              Selesaikan pembayaran dalam 30 menit. Lewat dari itu, order otomatis dibatalkan.
            </div>

            {error && (
              <div className="mt-4">
                <Alert type="error">{error}</Alert>
              </div>
            )}

            <button
              onClick={handlePay}
              disabled={processing}
              className="btn btn-primary mt-5 w-full py-3"
            >
              {processing && <Spinner />}
              {processing ? 'Memproses...' : 'Bayar Sekarang'}
            </button>

            <p className="mt-4 flex items-center justify-center gap-1.5 text-xs text-slate-500">
              <ShieldCheck className="size-4 text-emerald-600" />
              Transfer Bank · GoPay · QRIS · Kartu Kredit
            </p>
          </div>
        </aside>
      </div>
    </div>
  )
}
```

📄 `frontend/src/pages/customer/PaymentStatus.jsx`

```jsx
import { CircleCheck, CircleX, Clock, SearchX, TimerOff } from 'lucide-react'
import { useEffect, useState } from 'react'
import { Link, useParams } from 'react-router'
import Alert from '../../components/Alert'
import EmptyState from '../../components/EmptyState'
import PageLoader from '../../components/Loading'
import StatusBadge from '../../components/StatusBadge'
import api, { getErrorMessage } from '../../lib/api'
import { formatRupiah, formatShortDateTime } from '../../lib/format'
import { payWithSnap } from '../../lib/midtrans'

// Tampilan untuk setiap status order
const views = {
  pending: {
    icon: Clock,
    color: 'bg-amber-100 text-amber-600',
    title: 'Menunggu Pembayaran',
    text: 'Selesaikan pembayaran sebelum waktu habis. Halaman ini otomatis diperbarui setelah pembayaran diterima.',
  },
  paid: {
    icon: CircleCheck,
    color: 'bg-emerald-100 text-emerald-600',
    title: 'Pembayaran Berhasil',
    text: 'E-tiket sudah terbit dan dikirim ke email Anda. Tunjukkan QR code saat masuk ke lokasi acara.',
  },
  expired: {
    icon: TimerOff,
    color: 'bg-slate-100 text-slate-500',
    title: 'Order Kedaluwarsa',
    text: 'Batas waktu pembayaran sudah habis dan kuota tiket dikembalikan. Silakan pesan ulang.',
  },
  failed: {
    icon: CircleX,
    color: 'bg-rose-100 text-rose-600',
    title: 'Pembayaran Gagal',
    text: 'Pembayaran dibatalkan atau ditolak. Silakan pesan ulang.',
  },
}

// Hitung mundur menuju batas waktu pembayaran
function Countdown({ expiresAt }) {
  const [now, setNow] = useState(() => Date.now())

  useEffect(() => {
    const id = setInterval(() => setNow(Date.now()), 1000)
    return () => clearInterval(id)
  }, [])

  const diff = Math.max(0, new Date(expiresAt).getTime() - now)
  const minutes = String(Math.floor(diff / 60000)).padStart(2, '0')
  const seconds = String(Math.floor((diff % 60000) / 1000)).padStart(2, '0')

  return (
    <span className="font-mono text-3xl font-bold text-slate-900 tabular-nums">
      {minutes}:{seconds}
    </span>
  )
}

export default function PaymentStatus() {
  const { code } = useParams()
  const [order, setOrder] = useState(null)
  const [loading, setLoading] = useState(true)
  const [error, setError] = useState('')

  // Ambil data order. Selama masih "pending", cek ulang setiap 5 detik (polling)
  // karena status berubah di backend saat webhook Midtrans masuk.
  useEffect(() => {
    let active = true
    let timer

    function fetchOrder() {
      api
        .get(`/orders/${code}`)
        .then((res) => {
          if (!active) return
          setOrder(res.data.data)
          if (res.data.data.status === 'pending') {
            timer = setTimeout(fetchOrder, 5000)
          }
        })
        .catch((err) => active && setError(getErrorMessage(err)))
        .finally(() => active && setLoading(false))
    }

    fetchOrder()

    // Cleanup: hentikan polling saat pindah halaman
    return () => {
      active = false
      clearTimeout(timer)
    }
  }, [code])

  async function handlePayAgain() {
    try {
      // Snap token yang sama masih bisa dipakai selama order belum kedaluwarsa
      await payWithSnap(order.snap_token)
    } catch (err) {
      setError(err.message)
    }
  }

  if (loading) return <PageLoader text="Memeriksa status pembayaran..." />

  if (!order) {
    return (
      <div className="mx-auto max-w-xl px-4 py-16">
        <EmptyState
          icon={SearchX}
          title="Order tidak ditemukan"
          description={error}
          action={
            <Link to="/orders" className="btn btn-primary">
              Lihat Pesanan Saya
            </Link>
          }
        />
      </div>
    )
  }

  const view = views[order.status]
  const Icon = view.icon
  const tickets = order.items.flatMap((item) =>
    item.tickets.map((ticket) => ({ ...ticket, typeName: item.ticket_type.name })),
  )

  return (
    <div className="mx-auto max-w-2xl px-4 py-10 sm:px-6">
      {/* Kartu status */}
      <div className="card p-8 text-center">
        <div
          className={`mx-auto flex size-16 items-center justify-center rounded-full ${view.color}`}
        >
          <Icon className="size-8" />
        </div>
        <h1 className="mt-4 text-2xl font-bold text-slate-900">{view.title}</h1>
        <p className="mx-auto mt-2 max-w-md text-sm text-slate-500">{view.text}</p>

        {order.status === 'pending' && (
          <div className="mt-6">
            <p className="text-xs font-medium text-slate-500">Sisa waktu pembayaran</p>
            <Countdown expiresAt={order.expires_at} />
            <div className="mt-5">
              <button onClick={handlePayAgain} className="btn btn-primary px-8 py-3">
                Bayar Sekarang
              </button>
            </div>
          </div>
        )}

        {order.status === 'paid' && (
          <Link to="/my-tickets" className="btn btn-primary mt-6 px-8 py-3">
            Lihat Tiket Saya
          </Link>
        )}

        {['expired', 'failed'].includes(order.status) && (
          <Link to="/" className="btn btn-secondary mt-6 px-8 py-3">
            Cari Event Lain
          </Link>
        )}

        {error && (
          <div className="mt-4 text-left">
            <Alert type="error">{error}</Alert>
          </div>
        )}
      </div>

      {/* Detail order */}
      <div className="card mt-6 divide-y divide-slate-100">
        <div className="flex items-center justify-between p-5">
          <div>
            <p className="text-xs text-slate-500">Kode order</p>
            <p className="font-mono font-semibold text-slate-900">{order.order_code}</p>
          </div>
          <StatusBadge status={order.status} />
        </div>

        <ul className="space-y-3 p-5">
          {order.items.map((item) => (
            <li key={item.id} className="flex justify-between gap-4 text-sm">
              <div>
                <p className="font-medium text-slate-900">{item.ticket_type.event.title}</p>
                <p className="text-slate-500">
                  {item.ticket_type.name} × {item.qty}
                </p>
              </div>
              <span className="font-medium text-slate-900 tabular-nums">
                {formatRupiah(item.subtotal)}
              </span>
            </li>
          ))}
        </ul>

        <div className="flex justify-between p-5">
          <span className="font-semibold text-slate-900">Total</span>
          <span className="text-lg font-bold text-indigo-600">{formatRupiah(order.total)}</span>
        </div>

        <div className="grid grid-cols-2 gap-4 p-5 text-sm">
          <div>
            <p className="text-slate-500">Dipesan</p>
            <p className="font-medium text-slate-900">{formatShortDateTime(order.created_at)}</p>
          </div>
          <div>
            <p className="text-slate-500">{order.paid_at ? 'Dibayar' : 'Batas bayar'}</p>
            <p className="font-medium text-slate-900">
              {formatShortDateTime(order.paid_at ?? order.expires_at)}
            </p>
          </div>
        </div>

        {tickets.length > 0 && (
          <div className="p-5">
            <p className="text-sm font-semibold text-slate-900">Kode tiket</p>
            <div className="mt-3 flex flex-wrap gap-2">
              {tickets.map((ticket) => (
                <span
                  key={ticket.id}
                  className="rounded-lg bg-slate-100 px-2.5 py-1 font-mono text-xs text-slate-700"
                >
                  {ticket.code} · {ticket.typeName}
                </span>
              ))}
            </div>
          </div>
        )}
      </div>
    </div>
  )
}
```

📄 `frontend/src/pages/customer/MyOrders.jsx`

```jsx
import { ChevronRight, Receipt } from 'lucide-react'
import { useEffect, useState } from 'react'
import { Link } from 'react-router'
import EmptyState from '../../components/EmptyState'
import PageLoader from '../../components/Loading'
import PageHeader from '../../components/PageHeader'
import StatusBadge from '../../components/StatusBadge'
import api from '../../lib/api'
import { formatRupiah, formatShortDateTime } from '../../lib/format'

export default function MyOrders() {
  const [orders, setOrders] = useState([])
  const [loading, setLoading] = useState(true)

  useEffect(() => {
    api
      .get('/orders')
      .then((res) => setOrders(res.data.data))
      .finally(() => setLoading(false))
  }, [])

  if (loading) return <PageLoader />

  return (
    <div className="mx-auto max-w-4xl px-4 py-10 sm:px-6">
      <PageHeader title="Pesanan Saya" description="Riwayat semua pembelian tiket Anda." />

      {orders.length === 0 ? (
        <EmptyState
          icon={Receipt}
          title="Belum ada pesanan"
          description="Pesanan yang Anda buat akan muncul di sini."
          action={
            <Link to="/" className="btn btn-primary">
              Cari Event
            </Link>
          }
        />
      ) : (
        <div className="space-y-4">
          {orders.map((order) => {
            // Nama event (tanpa duplikat) dan ringkasan tiket
            const events = [...new Set(order.items.map((item) => item.ticket_type.event.title))]
            const summary = order.items
              .map((item) => `${item.qty}× ${item.ticket_type.name}`)
              .join(', ')

            return (
              <Link
                key={order.id}
                to={`/orders/${order.order_code}`}
                className="card group flex flex-col gap-4 p-5 transition hover:border-indigo-200 hover:shadow-md sm:flex-row sm:items-center"
              >
                <div className="min-w-0 flex-1">
                  <div className="flex flex-wrap items-center gap-2">
                    <span className="font-mono text-sm font-semibold text-slate-900">
                      {order.order_code}
                    </span>
                    <StatusBadge status={order.status} />
                  </div>
                  <p className="mt-2 truncate font-semibold text-slate-900">{events.join(', ')}</p>
                  <p className="text-sm text-slate-500">
                    {summary} · {formatShortDateTime(order.created_at)}
                  </p>
                </div>

                <div className="flex items-center justify-between gap-4 sm:justify-end">
                  <div className="text-right">
                    <p className="text-xs text-slate-500">Total</p>
                    <p className="font-bold text-slate-900">{formatRupiah(order.total)}</p>
                  </div>
                  <ChevronRight className="size-5 text-slate-400 transition group-hover:translate-x-1 group-hover:text-indigo-600" />
                </div>
              </Link>
            )
          })}
        </div>
      )}
    </div>
  )
}
```

Tambahkan route customer di 📄 `frontend/src/App.jsx`, di dalam blok `MainLayout` (sebelum route `*`):

```jsx
import Checkout from './pages/customer/Checkout'
import MyOrders from './pages/customer/MyOrders'
import PaymentStatus from './pages/customer/PaymentStatus'

        {/* Wajib login */}
        <Route element={<ProtectedRoute />}>
          <Route path="/checkout" element={<Checkout />} />
          <Route path="/orders" element={<MyOrders />} />
          <Route path="/orders/:code" element={<PaymentStatus />} />
        </Route>
```

💡 **Penjelasan:**
- Script `snap.js` dimuat **dinamis** hanya saat dibutuhkan, dengan atribut `data-client-key`.
- Semua callback Snap (`onSuccess`, `onPending`, `onError`, `onClose`) hanya mengarahkan ke halaman status.
  **Status tidak pernah diubah dari frontend**.
- `payWithSnap()` meneruskan objek callback **apa adanya**. Snap menolak callback bernilai `undefined`
  (`onSuccess should be of type function`), sehingga tombol bayar ulang di halaman status, yang tidak memakai callback,
  harus mengirim objek kosong.
- **Polling**: halaman status menanyakan `/api/orders/{code}` setiap 5 detik selama status masih `pending`.
  `active` dan `clearTimeout` di cleanup mencegah polling berjalan terus setelah pindah halaman.
- Selama order masih `pending`, tombol "Bayar Sekarang" membuka ulang popup dengan **Snap token yang sama**,
  karena token berlaku sampai batas waktu.

![Checkout](docs/screenshots/checkout.png)
![Popup Snap](docs/screenshots/snap-popup.png)

### 6.5 Mencoba pembayaran Sandbox

1. Login sebagai `budi@tiket.test`, buka sebuah event, pilih jumlah tiket, klik **Beli Tiket**, lalu di halaman Checkout
   klik **Bayar Sekarang**.
2. Di popup, pilih **Virtual Account → BCA**, lalu salin nomor VA.
3. Buka **Midtrans Payment Simulator** <https://simulator.sandbox.midtrans.com>, pilih BCA Virtual Account,
   tempel nomor VA, lalu bayar.
4. Untuk kartu kredit sandbox: `4811 1111 1111 1114`, CVV `123`, masa berlaku bebas di masa depan, OTP `112233`.

> Pada tahap ini status order **tetap pending** walaupun pembayaran berhasil di simulator, karena webhook belum dibuat.
> Inilah alasan P7 ada.

### 🧑‍🏫 Catatan Mengajar P6

- Tunjukkan transaksi yang masuk di **Dashboard Midtrans → Transactions**.
- Diskusi: "Kenapa `onSuccess` tidak boleh dipakai untuk menandai order lunas?" Jawaban: callback berjalan di browser,
  sehingga siapa pun bisa memanggilnya lewat DevTools tanpa membayar.
- Jika popup tidak muncul: cek `VITE_MIDTRANS_CLIENT_KEY`, restart Vite, dan lihat error di tab Console.

### ✅ Checkpoint P6

- [ ] Checkout mengembalikan `snap_token` dan popup Midtrans muncul
- [ ] Halaman status menampilkan hitung mundur dan tombol bayar ulang
- [ ] Halaman Pesanan menampilkan riwayat order

---

## P7 — Webhook, ngrok, Penerbitan Tiket & Email

**Tujuan:** menerima notifikasi pembayaran dari Midtrans dengan aman, menerbitkan tiket, dan mengirim email.

### 7.1 Konsep webhook yang aman

| Syarat | Implementasi |
|---|---|
| Hanya Midtrans yang boleh mengubah status | Verifikasi `signature_key = sha512(order_id + status_code + gross_amount + server_key)` |
| Notifikasi bisa datang lebih dari sekali | **Idempoten**: order yang sudah `paid` langsung dibalas 200 |
| Dua notifikasi bisa datang bersamaan | `lockForUpdate()` pada baris order |
| `gross_amount` berupa string `"150000.00"` | Dipakai **apa adanya** untuk signature (jangan di-cast ke int) |
| Midtrans mengirim ulang jika tidak dibalas 2xx | Selalu balas 200 setelah diproses |

Status Midtrans yang ditangani:

| `transaction_status` | Aksi |
|---|---|
| `settlement`, atau `capture` dengan `fraud_status = accept` | order → `paid`, isi `paid_at`, buat tiket, email "Pembayaran berhasil" |
| `expire` | order → `expired`, kembalikan kuota, email "Order kedaluwarsa" |
| `cancel`, `deny` | order → `failed`, kembalikan kuota, email |
| `pending` | hanya dicatat di tabel `payments` |

### 7.2 Email notifikasi (Mailtrap)

Tambahkan di 📄 `backend/.env` (dari **Mailtrap → Email Testing → Inbox → SMTP Settings**):

```env
MAIL_MAILER=smtp
MAIL_HOST=sandbox.smtp.mailtrap.io
MAIL_PORT=2525
MAIL_USERNAME=xxxxxxxxxxxxxx
MAIL_PASSWORD=xxxxxxxxxxxxxx
MAIL_FROM_ADDRESS="noreply@tiket-event.test"
MAIL_FROM_NAME="${APP_NAME}"
```

```bash
php artisan make:mail PaymentSuccessMail --markdown=mail.payment-success
php artisan make:mail OrderExpiredMail --markdown=mail.order-expired
```

📄 `backend/app/Mail/PaymentSuccessMail.php`

```php
<?php

namespace App\Mail;

use App\Models\Order;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class PaymentSuccessMail extends Mailable
{
    use Queueable, SerializesModels;

    // Koneksi SMTP bisa terputus sesaat (mis. Mailtrap menutup koneksi yang lama menganggur).
    // Coba kirim ulang maksimal 3 kali dengan jeda 10 detik, jangan langsung gagal.
    public $tries = 3;

    public $backoff = 10;

    public function __construct(public Order $order)
    {
        // Email baru dimasukkan ke antrean setelah transaksi database commit.
        // Jika transaksi gagal (rollback), email tidak pernah terkirim.
        $this->afterCommit();
    }

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: "Pembayaran Berhasil - {$this->order->order_code}",
        );
    }

    public function content(): Content
    {
        $this->order->loadMissing('user', 'items.ticketType.event', 'items.tickets');

        return new Content(
            markdown: 'mail.payment-success',
            with: [
                'ticketsUrl' => config('app.frontend_url').'/my-tickets',
            ],
        );
    }
}
```

📄 `backend/resources/views/mail/payment-success.blade.php`

```blade
<x-mail::message>
# Pembayaran Berhasil 🎉

Halo **{{ $order->user->name }}**,

Terima kasih! Pembayaran untuk order **{{ $order->order_code }}** sudah kami terima.

<x-mail::table>
| Tiket | Qty | Subtotal |
|:------|:---:|---------:|
@foreach ($order->items as $item)
| {{ $item->ticketType->event->title }} - {{ $item->ticketType->name }} | {{ $item->qty }} | Rp {{ number_format($item->subtotal(), 0, ',', '.') }} |
@endforeach
| **Total** | | **Rp {{ number_format($order->total, 0, ',', '.') }}** |
</x-mail::table>

**Kode tiket Anda:**

@foreach ($order->items as $item)
@foreach ($item->tickets as $ticket)
- {{ $ticket->code }} ({{ $item->ticketType->name }})
@endforeach
@endforeach

Tunjukkan QR code di halaman **Tiket Saya** kepada petugas saat masuk ke lokasi acara.

<x-mail::button :url="$ticketsUrl">
Lihat Tiket Saya
</x-mail::button>

Salam,<br>
{{ config('app.name') }}
</x-mail::message>
```

📄 `backend/app/Mail/OrderExpiredMail.php`

```php
<?php

namespace App\Mail;

use App\Models\Order;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class OrderExpiredMail extends Mailable
{
    use Queueable, SerializesModels;

    // Sama seperti PaymentSuccessMail: coba ulang jika koneksi SMTP terputus
    public $tries = 3;

    public $backoff = 10;

    public function __construct(public Order $order)
    {
        $this->afterCommit();
    }

    public function envelope(): Envelope
    {
        $label = $this->order->status === 'expired' ? 'Kedaluwarsa' : 'Gagal';

        return new Envelope(
            subject: "Order {$label} - {$this->order->order_code}",
        );
    }

    public function content(): Content
    {
        $this->order->loadMissing('user');

        return new Content(
            markdown: 'mail.order-expired',
            with: [
                'eventsUrl' => config('app.frontend_url'),
            ],
        );
    }
}
```

📄 `backend/resources/views/mail/order-expired.blade.php`

```blade
<x-mail::message>
# Order {{ $order->status === 'expired' ? 'Kedaluwarsa' : 'Gagal' }}

Halo **{{ $order->user->name }}**,

@if ($order->status === 'expired')
Order **{{ $order->order_code }}** tidak dibayar sampai batas waktu, sehingga order dibatalkan otomatis.
@else
Pembayaran untuk order **{{ $order->order_code }}** dibatalkan atau ditolak.
@endif

Tiket yang sempat dipesan sudah dikembalikan ke kuota. Jika masih ingin hadir, silakan pesan ulang.

<x-mail::button :url="$eventsUrl">
Lihat Event
</x-mail::button>

Salam,<br>
{{ config('app.name') }}
</x-mail::message>
```

💡 **Penjelasan:**
- **Markdown mail** menghasilkan email HTML yang rapi dari komponen `<x-mail::message>`, `<x-mail::table>`, dan `<x-mail::button>`.
- `Mail::to(...)->queue(...)` **memasukkan email ke antrean** (tabel `jobs`). Webhook tidak perlu menunggu proses SMTP
  yang lambat, sehingga Midtrans cepat mendapat balasan 200.
- `$this->afterCommit()` membuat email baru masuk antrean **setelah transaksi database berhasil**. Jika transaksi gagal, email tidak terkirim.
- Antrean diproses oleh worker yang harus selalu berjalan: `php artisan queue:work`.
- `$tries = 3` dan `$backoff = 10` membuat email **dicoba ulang** (jeda 10 detik) bila pengiriman gagal. Ini penting
  karena Mailtrap menutup koneksi SMTP yang menganggur ±1,5 menit, sedangkan worker memakai ulang koneksi lama.
  Tanpa ini, `queue:work` hanya mencoba **sekali** dan email langsung masuk `failed_jobs`.
- Jangan menaruh blok Markdown dengan indentasi di file blade email, karena indentasi 4 spasi dianggap blok kode.

### 7.3 OrderService versi lengkap

Ganti seluruh isi file OrderService dengan versi lengkap berikut:

📄 `backend/app/Services/OrderService.php`

```php
<?php

namespace App\Services;

use App\Mail\OrderExpiredMail;
use App\Mail\PaymentSuccessMail;
use App\Models\Order;
use App\Models\Ticket;
use App\Models\TicketType;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Logika bisnis order: checkout, menerima notifikasi pembayaran,
 * menerbitkan tiket, dan membatalkan order.
 */
class OrderService
{
    public function __construct(private MidtransService $midtrans) {}

    /**
     * Buat order baru + tahan kuota tiket, lalu minta Snap token ke Midtrans.
     *
     * @param  array<int, array{ticket_type_id: int, qty: int}>  $items
     */
    public function checkout(User $user, array $items): Order
    {
        $order = DB::transaction(function () use ($user, $items) {
            $total = 0;
            $lines = [];

            // Urutkan berdasarkan id supaya semua request mengunci baris
            // dengan urutan yang sama (menghindari deadlock)
            foreach (collect($items)->sortBy('ticket_type_id') as $item) {
                // lockForUpdate(): baris ticket_type dikunci sampai transaksi selesai.
                // Request lain yang membeli jenis tiket yang sama harus MENUNGGU,
                // sehingga tiket tidak terjual melebihi kuota (overselling).
                $ticketType = TicketType::with('event')
                    ->lockForUpdate()
                    ->findOrFail($item['ticket_type_id']);

                if ($ticketType->event->status !== 'published') {
                    throw ValidationException::withMessages([
                        'items' => "Tiket {$ticketType->name} belum dijual.",
                    ]);
                }

                if ($ticketType->remaining() < $item['qty']) {
                    throw ValidationException::withMessages([
                        'items' => "Sisa kuota tiket {$ticketType->name} tinggal {$ticketType->remaining()}.",
                    ]);
                }

                // Kuota langsung "ditahan" untuk order ini
                $ticketType->increment('sold', $item['qty']);

                $lines[] = [
                    'ticket_type_id' => $ticketType->id,
                    'qty' => $item['qty'],
                    'price' => $ticketType->price, // harga disalin saat checkout
                ];
                $total += $ticketType->price * $item['qty'];
            }

            $order = $user->orders()->create([
                'order_code' => $this->generateOrderCode(),
                'total' => $total,
                'status' => 'pending',
                'expires_at' => now()->addMinutes(config('midtrans.expiry_minutes')),
            ]);
            $order->items()->createMany($lines);

            return $order;
        });

        // Snap token diminta DI LUAR transaksi supaya lock database
        // tidak tertahan selama menunggu respons HTTP dari Midtrans.
        try {
            $order->update(['snap_token' => $this->midtrans->createSnapToken($order)]);
        } catch (Throwable $e) {
            report($e); // catat ke storage/logs/laravel.log
            $this->cancel($order, 'failed', sendEmail: false);
            abort(502, 'Gagal terhubung ke Midtrans. Silakan coba lagi.');
        }

        return $order;
    }

    /**
     * Proses notifikasi (webhook) dari Midtrans.
     * Signature sudah diverifikasi di controller sebelum method ini dipanggil.
     */
    public function handleNotification(array $payload): void
    {
        DB::transaction(function () use ($payload) {
            // Kunci baris order: jika Midtrans mengirim notifikasi yang sama
            // dua kali bersamaan, keduanya diproses bergantian (tidak dobel).
            $order = Order::where('order_code', $payload['order_id'])->lockForUpdate()->first();

            if (! $order) {
                Log::warning('Notifikasi Midtrans untuk order yang tidak dikenal', $payload);

                return;
            }

            // IDEMPOTEN: order yang sudah lunas tidak diproses lagi,
            // jadi walaupun webhook datang berkali-kali, tiket & email tidak dobel.
            if ($order->status === 'paid') {
                return;
            }

            // Simpan log setiap notifikasi untuk keperluan audit/debugging
            $order->payments()->create([
                'transaction_id' => $payload['transaction_id'] ?? null,
                'payment_type' => $payload['payment_type'] ?? null,
                'transaction_status' => $payload['transaction_status'],
                'raw_response' => $payload,
            ]);

            // Order yang sudah expired/failed juga tidak diubah lagi
            // (mencegah kuota dikembalikan dua kali)
            if ($order->status !== 'pending') {
                return;
            }

            $status = $payload['transaction_status'];
            $fraud = $payload['fraud_status'] ?? 'accept';

            if ($status === 'settlement' || ($status === 'capture' && $fraud === 'accept')) {
                $this->markAsPaid($order);
            } elseif ($status === 'expire') {
                $this->cancel($order, 'expired');
            } elseif (in_array($status, ['cancel', 'deny'])) {
                $this->cancel($order, 'failed');
            }
            // Status lain (mis. "pending") cukup dicatat di tabel payments
        });
    }

    /**
     * Tandai order lunas, terbitkan tiket (1 tiket per orang), lalu kirim email.
     */
    public function markAsPaid(Order $order): void
    {
        $order->update(['status' => 'paid', 'paid_at' => now()]);

        foreach ($order->items as $item) {
            for ($i = 0; $i < $item->qty; $i++) {
                $item->tickets()->create(['code' => $this->generateTicketCode()]);
            }
        }

        // Masuk antrean (queue) dan baru dikirim SETELAH transaksi commit
        // (lihat afterCommit() di PaymentSuccessMail)
        Mail::to($order->user)->queue(new PaymentSuccessMail($order));
    }

    /**
     * Batalkan order (expired / failed) dan kembalikan kuota tiket.
     */
    public function cancel(Order $order, string $status, bool $sendEmail = true): void
    {
        DB::transaction(function () use ($order, $status, $sendEmail) {
            $order->update(['status' => $status]);
            $order->releaseQuota();

            if ($sendEmail) {
                Mail::to($order->user)->queue(new OrderExpiredMail($order));
            }
        });
    }

    /**
     * Cadangan jika webhook "expire" tidak pernah datang, misalnya customer
     * menutup popup Snap tanpa memilih metode pembayaran (Midtrans tidak
     * mencatat transaksi apa pun, sehingga tidak akan mengirim notifikasi).
     * Dipanggil oleh scheduler lewat command orders:expire.
     */
    public function expireOverdueOrders(): int
    {
        // Beri jeda 5 menit setelah expires_at agar notifikasi Midtrans
        // yang terlambat masih sempat diproses lebih dulu.
        $orderIds = Order::where('status', 'pending')
            ->where('expires_at', '<', now()->subMinutes(5))
            ->pluck('id');

        $count = 0;

        foreach ($orderIds as $id) {
            DB::transaction(function () use ($id, &$count) {
                $order = Order::lockForUpdate()->find($id);

                // Cek ulang: bisa saja webhook sudah mengubah statusnya
                if ($order->status === 'pending') {
                    $this->cancel($order, 'expired');
                    $count++;
                }
            });
        }

        return $count;
    }

    private function generateOrderCode(): string
    {
        // Contoh: INV-20261014-K7Q2XM
        return 'INV-'.now()->format('Ymd').'-'.Str::upper(Str::random(6));
    }

    private function generateTicketCode(): string
    {
        // Contoh: TKT-9F2KD81QZA (inilah isi QR code)
        do {
            $code = 'TKT-'.Str::upper(Str::random(10));
        } while (Ticket::where('code', $code)->exists());

        return $code;
    }
}
```

💡 **Penjelasan:**
- `handleNotification()` mengunci order, mencatat log ke `payments`, lalu mengubah status. Pengecekan
  `status !== 'pending'` mencegah kuota dikembalikan dua kali jika notifikasi `expire` datang berulang.
- `markAsPaid()` membuat **satu tiket per qty** dengan kode unik `TKT-XXXXXXXXXX`.
- `cancel()` dipakai ulang di 3 tempat: gagal minta Snap token, webhook expire/cancel/deny, dan scheduler (P8).
- `expireOverdueOrders()` akan dipanggil scheduler di P8.

### 7.4 Controller & route webhook

```bash
php artisan make:controller MidtransNotificationController --invokable
```

📄 `backend/app/Http/Controllers/MidtransNotificationController.php`

```php
<?php

namespace App\Http\Controllers;

use App\Services\MidtransService;
use App\Services\OrderService;
use Illuminate\Http\Request;

class MidtransNotificationController extends Controller
{
    // POST /api/midtrans/notification (dipanggil oleh server Midtrans, tanpa login)
    public function __invoke(Request $request, MidtransService $midtrans, OrderService $orders)
    {
        $payload = $request->all();

        // 1. Tolak request yang bukan dari Midtrans
        if (! $midtrans->isValidSignature($payload)) {
            return response()->json(['message' => 'Signature tidak valid.'], 403);
        }

        // 2. Proses status pembayaran
        $orders->handleNotification($payload);

        // 3. Balas 200 agar Midtrans tidak mengirim ulang notifikasi
        return response()->json(['message' => 'OK']);
    }
}
```

Tambahkan di 📄 `backend/routes/api.php` (baris `use` di bagian atas file), **di luar** grup `auth:sanctum`:

```php
use App\Http\Controllers\MidtransNotificationController;

// Webhook Midtrans: dipanggil server Midtrans, keamanannya lewat signature_key
Route::post('/midtrans/notification', MidtransNotificationController::class);
```

💡 **Penjelasan:** webhook tidak memakai login karena yang memanggil adalah server Midtrans. Keamanannya dijamin oleh
**signature**: hanya pihak yang tahu Server Key yang bisa membuat signature yang benar.

### 7.5 ngrok: membuat URL publik

Midtrans tidak bisa memanggil `localhost`. ngrok membuat terowongan dari internet ke laptop kita.

```bash
ngrok version                                  # minimal 3.20.0
ngrok config add-authtoken <AUTHTOKEN_ANDA>   # sekali saja
ngrok http 8000
```

> ⚠️ **Pengguna Laragon:** ngrok bawaan Laragon versi lama (3.1.0) dan ditolak server ngrok dengan error
> `ERR_NGROK_121 ... minimum supported agent version ... is "3.20.0"`. Jalankan `ngrok update`, atau unduh versi terbaru
> dari <https://ngrok.com/download> lalu timpa `C:\laragon\bin\ngrok\ngrok.exe`.

Salin URL HTTPS pada baris **Forwarding** (contoh: `https://nama-acak.ngrok-free.dev`), lalu di **Dashboard Midtrans Sandbox** buka menu
**Settings → Configuration** (cari isian **Payment Notification URL**) dan isi:

```text
https://nama-acak.ngrok-free.dev/api/midtrans/notification
```

Jalankan 3 terminal: `php artisan serve`, `php artisan queue:work`, dan `ngrok http 8000`.
Ulangi pembayaran lewat simulator, lalu amati:

1. Inspector ngrok di <http://127.0.0.1:4040> menampilkan request masuk dari Midtrans.
2. Halaman status di React berubah menjadi **Pembayaran Berhasil** dalam ≤5 detik.
3. Tabel `tickets` dan `payments` terisi.
4. Email masuk ke inbox Mailtrap.

> Akun ngrok gratis kini mendapat **satu domain tetap** (`*.ngrok-free.dev`), sehingga URL-nya tidak berubah walaupun ngrok
> di-restart dan Notification URL cukup diisi sekali. Jika URL Anda ternyata berubah (versi/akun lama), perbarui
> Notification URL di dashboard Midtrans setiap kali ngrok dijalankan.
>
> Setelah aplikasi di-deploy (P10), Notification URL di dashboard tetap ke ngrok. VPS memakai `MIDTRANS_NOTIFICATION_URL`
> di `.env`-nya sendiri, jadi laptop dan VPS bisa menerima webhook bersamaan.

![Status pembayaran](docs/screenshots/payment-status.png)

### 7.6 Notifikasi yang benar-benar dikirim Midtrans

Hasil pengamatan di inspector ngrok saat proyek ini diuji dengan Midtrans Sandbox:

| Kejadian | `transaction_status` | `status_code` | Hasil di aplikasi |
|---|---|---|---|
| Customer memilih VA BCA di popup | `pending` | `"201"` | Dicatat di `payments`, order tetap `pending` |
| VA dibayar di simulator | `settlement` | `"200"` | Order `paid`, tiket terbit, email "Pembayaran Berhasil" |
| Transaksi kedaluwarsa | `expire` | `"202"` | Order `expired`, kuota kembali, email "Order Kedaluwarsa" |
| Transaksi dibatalkan | `cancel` | `"202"` | Order `failed`, kuota kembali, email |

Contoh isi notifikasi `settlement` (header `User-Agent: Veritrans`, `Content-Type: application/json`):

```json
{
  "transaction_time": "2026-10-14 21:53:12",
  "transaction_status": "settlement",
  "transaction_id": "eb7e438a-9a65-4dad-b4f6-e0548a9078f1",
  "status_message": "midtrans payment notification",
  "status_code": "200",
  "signature_key": "81a10535...bbc4548d",
  "settlement_time": "2026-10-14 21:53:20",
  "payment_type": "bank_transfer",
  "va_numbers": [{ "va_number": "17636762572914446800903", "bank": "bca" }],
  "order_id": "INV-20261014-AGGCCZ",
  "merchant_id": "G123456789",
  "gross_amount": "100000.00",
  "fraud_status": "accept",
  "currency": "IDR"
}
```

💡 **Penjelasan:**
- Satu pembayaran VA menghasilkan **minimal dua** notifikasi: `pending` lalu `settlement`. Karena itu status `pending` harus
  ditangani (cukup dicatat), bukan dianggap error.
- `status_code` berbeda-beda (`201`, `200`, `202`). Inilah alasan signature dihitung dari `status_code` **milik payload**,
  bukan angka `200` yang ditulis langsung di kode.
- `gross_amount` memang string `"100000.00"`, bukan angka `100000`.

### 🧑‍🏫 Catatan Mengajar P7

- Demo serangan: kirim notifikasi palsu dari Postman (**folder 4 → signature palsu**). Hasilnya 403.
  Untuk request **Notifikasi settlement**, isi dulu variabel koleksi `server_key` dan jalankan request **Checkout** di folder 3 agar
  `order_code` terisi. Signature dihitung otomatis oleh script Postman.
- Demo idempoten: kirim notifikasi `settlement` yang sama dua kali. Jumlah tiket tidak bertambah.
  Cara paling meyakinkan: di inspector ngrok (<http://127.0.0.1:4040>) pilih notifikasi `settlement` asli dari Midtrans,
  lalu klik **Replay**. Signature-nya asli sehingga lolos verifikasi, tetapi tiket dan email tetap tidak dobel.
- Jika jaringan kelas memblokir ngrok, gunakan `php artisan midtrans:simulate` (lihat P8). Konsep yang dipelajari tetap sama.
- Lihat isi `storage/logs/laravel.log` saat ada error 500.

### ✅ Checkpoint P7

- [ ] Pembayaran di simulator membuat order `paid` dan tiket terbit
- [ ] Notifikasi palsu ditolak 403, notifikasi ganda tidak membuat tiket dobel
- [ ] Email "Pembayaran Berhasil" muncul di Mailtrap

---

## P8 — Tiket Saya + QR, Expire Otomatis

**Tujuan:** menampilkan tiket dengan QR code, membatalkan order yang tidak dibayar secara otomatis, dan membuat simulator webhook.

### 8.1 Backend "Tiket Saya"

```bash
php artisan make:controller MyTicketController --invokable
```

📄 `backend/app/Http/Controllers/MyTicketController.php`

```php
<?php

namespace App\Http\Controllers;

use App\Http\Resources\TicketResource;
use App\Models\Ticket;
use Illuminate\Http\Request;

class MyTicketController extends Controller
{
    // GET /api/my-tickets
    public function __invoke(Request $request)
    {
        $tickets = Ticket::with('orderItem.ticketType.event', 'orderItem.order.user')
            // whereHas: filter berdasarkan relasi (tiket milik user ini & order sudah lunas)
            ->whereHas('orderItem.order', function ($query) use ($request) {
                $query->where('user_id', $request->user()->id)
                    ->where('status', 'paid');
            })
            ->latest()
            ->get();

        return TicketResource::collection($tickets);
    }
}
```

Tambahkan di `routes/api.php` (baris `use` di bagian atas file, route di dalam grup `auth:sanctum`):

```php
use App\Http\Controllers\MyTicketController;

    Route::get('/my-tickets', MyTicketController::class);
```

💡 **Penjelasan:** `whereHas('orderItem.order', ...)` memfilter tiket berdasarkan relasi bertingkat: hanya tiket milik
user yang login dan order-nya sudah `paid`.

### 8.2 Frontend "Tiket Saya" + QR

Di terminal frontend (folder `frontend`):

```bash
npm install react-qr-code
```

📄 `frontend/src/pages/customer/MyTickets.jsx`

```jsx
import { CalendarDays, CircleCheck, MapPin, Ticket, X } from 'lucide-react'
import { useEffect, useState } from 'react'
import QRCode from 'react-qr-code'
import { Link } from 'react-router'
import EmptyState from '../../components/EmptyState'
import PageLoader from '../../components/Loading'
import PageHeader from '../../components/PageHeader'
import api from '../../lib/api'
import { formatDateTime, formatShortDateTime } from '../../lib/format'

// Kartu berbentuk tiket: info di kiri, QR code di kanan
function TicketCard({ ticket, onShowQr }) {
  const used = Boolean(ticket.checked_in_at)

  return (
    <div className={`card relative flex overflow-hidden ${used ? 'opacity-70' : ''}`}>
      <div className="w-1.5 shrink-0 bg-linear-to-b from-indigo-500 to-violet-500" />

      <div className="min-w-0 flex-1 p-5">
        <span className="inline-flex rounded-md bg-indigo-50 px-2 py-0.5 text-xs font-semibold text-indigo-700">
          {ticket.ticket_type}
        </span>
        <h3 className="mt-2 truncate text-lg font-bold text-slate-900">{ticket.event.title}</h3>
        <p className="mt-1 flex items-center gap-1.5 text-sm text-slate-500">
          <CalendarDays className="size-4 shrink-0" />
          <span className="truncate">{formatDateTime(ticket.event.start_at)}</span>
        </p>
        <p className="mt-0.5 flex items-center gap-1.5 text-sm text-slate-500">
          <MapPin className="size-4 shrink-0" />
          <span className="truncate">{ticket.event.venue}</span>
        </p>

        <div className="mt-4 text-xs">
          {used ? (
            <span className="inline-flex items-center gap-1 font-medium text-emerald-700">
              <CircleCheck className="size-4" /> Check-in{' '}
              {formatShortDateTime(ticket.checked_in_at)}
            </span>
          ) : (
            <span className="text-slate-500">Atas nama {ticket.holder_name}</span>
          )}
        </div>
      </div>

      {/* Garis sobekan tiket */}
      <div className="relative border-l-2 border-dashed border-slate-200">
        <span className="absolute -top-3 -left-[13px] size-6 rounded-full bg-slate-50" />
        <span className="absolute -bottom-3 -left-[13px] size-6 rounded-full bg-slate-50" />
      </div>

      <button
        onClick={() => onShowQr(ticket)}
        className="flex shrink-0 flex-col items-center justify-center gap-2 p-4 transition hover:bg-slate-50"
        title="Perbesar QR"
      >
        <QRCode value={ticket.code} size={88} />
        <span className="font-mono text-[10px] text-slate-500">{ticket.code}</span>
      </button>
    </div>
  )
}

// Popup QR berukuran besar agar mudah di-scan petugas
function QrModal({ ticket, onClose }) {
  return (
    <div
      className="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/60 p-4 backdrop-blur-sm"
      onClick={onClose}
    >
      <div
        className="card relative w-full max-w-sm p-8 text-center"
        onClick={(e) => e.stopPropagation()} // klik di dalam kartu tidak menutup popup
      >
        <button
          onClick={onClose}
          className="absolute top-4 right-4 text-slate-400 hover:text-slate-600"
        >
          <X className="size-5" />
        </button>
        <p className="text-sm font-semibold text-indigo-600">{ticket.ticket_type}</p>
        <h3 className="mt-1 text-lg font-bold text-slate-900">{ticket.event.title}</h3>
        <div className="mx-auto mt-6 w-fit rounded-2xl border border-slate-200 bg-white p-4">
          <QRCode value={ticket.code} size={220} />
        </div>
        <p className="mt-4 font-mono text-lg font-semibold tracking-wider text-slate-900">
          {ticket.code}
        </p>
        <p className="mt-2 text-xs text-slate-500">
          Tunjukkan QR code ini kepada petugas di pintu masuk.
        </p>
      </div>
    </div>
  )
}

export default function MyTickets() {
  const [tickets, setTickets] = useState([])
  const [loading, setLoading] = useState(true)
  const [activeTicket, setActiveTicket] = useState(null) // tiket yang QR-nya diperbesar

  useEffect(() => {
    api
      .get('/my-tickets')
      .then((res) => setTickets(res.data.data))
      .finally(() => setLoading(false))
  }, [])

  if (loading) return <PageLoader />

  return (
    <div className="mx-auto max-w-5xl px-4 py-10 sm:px-6">
      <PageHeader
        title="Tiket Saya"
        description="Klik QR code untuk memperbesar saat check-in di lokasi acara."
      />

      {tickets.length === 0 ? (
        <EmptyState
          icon={Ticket}
          title="Belum ada tiket"
          description="Tiket muncul di sini setelah pembayaran berhasil."
          action={
            <Link to="/" className="btn btn-primary">
              Cari Event
            </Link>
          }
        />
      ) : (
        <div className="grid gap-5 lg:grid-cols-2">
          {tickets.map((ticket) => (
            <TicketCard key={ticket.id} ticket={ticket} onShowQr={setActiveTicket} />
          ))}
        </div>
      )}

      {activeTicket && <QrModal ticket={activeTicket} onClose={() => setActiveTicket(null)} />}
    </div>
  )
}
```

Tambahkan route di blok `ProtectedRoute` pada `App.jsx`:

```jsx
import MyTickets from './pages/customer/MyTickets'

          <Route path="/my-tickets" element={<MyTickets />} />
```

💡 **Penjelasan:**
- `<QRCode value={ticket.code} />` menggambar QR dari **kode tiket**. Isi QR cukup kode unik; data lain diambil dari server saat scan.
- QR dibuat di frontend, sehingga backend tidak perlu menyimpan gambar.
- Modal memperbesar QR agar mudah di-scan dari layar HP.

![Tiket Saya](docs/screenshots/my-tickets.png)

### 8.3 Expire otomatis dengan scheduler

**Jebakan:** jika customer menutup popup Snap **tanpa memilih metode pembayaran**, Midtrans tidak pernah mencatat
transaksinya, sehingga **webhook `expire` tidak akan pernah datang**. Kuota tiket tertahan selamanya.
Solusinya: command terjadwal yang membatalkan order `pending` yang sudah lewat batas waktu.

```bash
php artisan make:command ExpirePendingOrders
```

📄 `backend/app/Console/Commands/ExpirePendingOrders.php`

```php
<?php

namespace App\Console\Commands;

use App\Services\OrderService;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('orders:expire')]
#[Description('Batalkan order pending yang sudah melewati batas waktu pembayaran')]
class ExpirePendingOrders extends Command
{
    /**
     * Execute the console command.
     */
    public function handle(OrderService $orders): int
    {
        $count = $orders->expireOverdueOrders();

        $this->info("{$count} order ditandai expired.");

        return self::SUCCESS;
    }
}
```

📄 `backend/routes/console.php`

```php
<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Setiap menit: batalkan order pending yang sudah lewat batas waktu bayar.
// Jalankan saat development dengan: php artisan schedule:work
Schedule::command('orders:expire')->everyMinute();
```

Jalankan scheduler saat development:

```bash
php artisan schedule:work
```

💡 **Penjelasan:**
- `expireOverdueOrders()` (sudah ditulis di P7) memberi jeda 5 menit setelah `expires_at`, agar notifikasi Midtrans
  yang terlambat masih sempat diproses lebih dulu.
- Setiap order dikunci (`lockForUpdate`) dan dicek ulang statusnya, karena bisa saja webhook mengubahnya di saat yang sama.
- Di server produksi, `schedule:work` diganti cron yang menjalankan `php artisan schedule:run` setiap menit
  (lihat P10, 10.5 Langkah 11).

### 8.4 Simulator webhook (tanpa ngrok)

Command khusus development untuk meniru notifikasi Midtrans, lengkap dengan signature yang valid:

```bash
php artisan make:command SimulateMidtransNotification
```

📄 `backend/app/Console/Commands/SimulateMidtransNotification.php`

```php
<?php

namespace App\Console\Commands;

use App\Models\Order;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

/**
 * KHUSUS DEVELOPMENT.
 * Meniru notifikasi Midtrans ke webhook lokal, lengkap dengan signature_key yang valid.
 * Berguna saat ngrok tidak bisa dipakai (mis. jaringan kelas memblokir).
 *
 * Contoh: php artisan midtrans:simulate INV-20261014-ABC123 settlement
 */
#[Signature('midtrans:simulate {order_code} {status=settlement : settlement|pending|expire|cancel|deny}')]
#[Description('[DEV] Kirim notifikasi Midtrans palsu (bertanda tangan) ke webhook lokal')]
class SimulateMidtransNotification extends Command
{
    public function handle(): int
    {
        if (app()->isProduction()) {
            $this->error('Command ini hanya untuk development.');

            return self::FAILURE;
        }

        $order = Order::where('order_code', $this->argument('order_code'))->first();

        if (! $order) {
            $this->error('Order tidak ditemukan.');

            return self::FAILURE;
        }

        $status = $this->argument('status');
        $statusCode = in_array($status, ['settlement', 'capture']) ? '200' : ($status === 'pending' ? '201' : '202');
        // Midtrans mengirim gross_amount sebagai string dengan 2 desimal
        $grossAmount = number_format($order->total, 2, '.', '');

        $payload = [
            'transaction_status' => $status,
            'status_code' => $statusCode,
            'order_id' => $order->order_code,
            'gross_amount' => $grossAmount,
            'payment_type' => 'bank_transfer',
            'transaction_id' => (string) Str::uuid(),
            'fraud_status' => 'accept',
            'signature_key' => hash('sha512', $order->order_code.$statusCode.$grossAmount.config('midtrans.server_key')),
        ];

        // Kirim ke endpoint webhook yang sama dengan yang dipanggil Midtrans
        $response = Http::post(url('/api/midtrans/notification'), $payload);

        $this->info("Webhook membalas: {$response->status()} {$response->body()}");
        $this->info('Status order sekarang: '.$order->fresh()->status);

        return self::SUCCESS;
    }
}
```

```bash
php artisan midtrans:simulate INV-20261014-ABC123 settlement
php artisan midtrans:simulate INV-20261014-ABC123 expire
```

> Command ini mengirim HTTP ke `APP_URL`, jadi `php artisan serve` harus sedang berjalan.

### 🧑‍🏫 Catatan Mengajar P8

- Uji scheduler dengan memajukan waktu: ubah `expires_at` sebuah order pending di database menjadi 10 menit lalu,
  lalu jalankan `php artisan orders:expire`. Kuota kembali dan email "Order Kedaluwarsa" masuk antrean.
- Diskusi: "Apa yang terjadi jika scheduler dan webhook berjalan bersamaan?" Jawabannya: lock + cek ulang status.

### ✅ Checkpoint P8

- [ ] Halaman Tiket Saya menampilkan QR untuk setiap tiket lunas
- [ ] `php artisan orders:expire` membatalkan order basi dan mengembalikan kuota
- [ ] `php artisan midtrans:simulate` mengubah order menjadi `paid`

---

## P9 — Scanner Check-in, Transaksi & Dashboard

**Tujuan:** admin bisa men-scan QR di pintu masuk, melihat semua transaksi, dan memantau ringkasan penjualan.

### 9.1 Backend

```bash
php artisan make:request Admin/CheckinRequest
php artisan make:controller Admin/CheckinController --invokable
php artisan make:controller Admin/OrderController
php artisan make:controller Admin/StatsController --invokable
```

📄 `backend/app/Http/Requests/Admin/CheckinRequest.php`

```php
<?php

namespace App\Http\Requests\Admin;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class CheckinRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'code' => ['required', 'string', 'max:50'],
        ];
    }
}
```

📄 `backend/app/Http/Controllers/Admin/CheckinController.php`

```php
<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\CheckinRequest;
use App\Http\Resources\TicketResource;
use App\Models\Ticket;

class CheckinController extends Controller
{
    // POST /api/admin/checkin { "code": "TKT-XXXXXXXXXX" }
    public function __invoke(CheckinRequest $request)
    {
        $ticket = Ticket::with('orderItem.order.user', 'orderItem.ticketType.event')
            ->where('code', $request->code)
            ->first();

        // 1. Tiket harus ada
        if (! $ticket) {
            return response()->json(['message' => 'Tiket tidak ditemukan.'], 404);
        }

        // 2. Order harus sudah dibayar
        if ($ticket->orderItem->order->status !== 'paid') {
            return response()->json(['message' => 'Order tiket ini belum lunas.'], 422);
        }

        // 3. Tiket belum pernah dipakai
        if ($ticket->checked_in_at) {
            return response()->json([
                'message' => 'Tiket sudah dipakai check-in pada '.$ticket->checked_in_at->format('d/m/Y H:i').'.',
                'data' => new TicketResource($ticket),
            ], 422);
        }

        $ticket->update(['checked_in_at' => now()]);

        return (new TicketResource($ticket))->additional(['message' => 'Check-in berhasil.']);
    }
}
```

📄 `backend/app/Http/Controllers/Admin/OrderController.php`

```php
<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Resources\OrderResource;
use App\Models\Order;
use Illuminate\Http\Request;

class OrderController extends Controller
{
    // GET /api/admin/orders?status=paid&search=budi&page=2
    public function index(Request $request)
    {
        $orders = Order::with('user', 'items.ticketType.event')
            ->when($request->status, fn ($query, $status) => $query->where('status', $status))
            ->when($request->search, function ($query, $search) {
                $query->where(function ($q) use ($search) {
                    $q->where('order_code', 'like', "%{$search}%")
                        ->orWhereHas('user', fn ($u) => $u->where('name', 'like', "%{$search}%")
                            ->orWhere('email', 'like', "%{$search}%"));
                });
            })
            ->latest()
            ->paginate(10); // response otomatis berisi data, links, dan meta

        return OrderResource::collection($orders);
    }
}
```

📄 `backend/app/Http/Controllers/Admin/StatsController.php`

```php
<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Resources\EventResource;
use App\Http\Resources\OrderResource;
use App\Models\Event;
use App\Models\Order;
use App\Models\Ticket;

class StatsController extends Controller
{
    // GET /api/admin/stats — ringkasan untuk halaman Dashboard
    public function __invoke()
    {
        $events = Event::withSum('ticketTypes as tickets_sold', 'sold')
            ->withSum('ticketTypes as tickets_quota', 'quota')
            ->orderBy('start_at')
            ->get();

        $recentOrders = Order::with('user')->latest()->take(5)->get();

        return response()->json([
            'data' => [
                'revenue' => (int) Order::where('status', 'paid')->sum('total'),
                'paid_orders' => Order::where('status', 'paid')->count(),
                'pending_orders' => Order::where('status', 'pending')->count(),
                'tickets_issued' => Ticket::count(),
                'tickets_checked_in' => Ticket::whereNotNull('checked_in_at')->count(),
                'events' => EventResource::collection($events),
                'recent_orders' => OrderResource::collection($recentOrders),
            ],
        ]);
    }
}
```

Route API sekarang sudah **lengkap**:

📄 `backend/routes/api.php`

```php
<?php

use App\Http\Controllers\Admin;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\CheckoutController;
use App\Http\Controllers\EventController;
use App\Http\Controllers\MidtransNotificationController;
use App\Http\Controllers\MyTicketController;
use App\Http\Controllers\OrderController;
use Illuminate\Support\Facades\Route;

/*
| Semua route di file ini otomatis berawalan /api
*/

// ---------- Publik (tanpa login) ----------
Route::get('/events', [EventController::class, 'index']);
Route::get('/events/{slug}', [EventController::class, 'show']);

Route::post('/register', [AuthController::class, 'register']);
Route::post('/login', [AuthController::class, 'login']);

// Webhook Midtrans: dipanggil server Midtrans, keamanannya lewat signature_key
Route::post('/midtrans/notification', MidtransNotificationController::class);

// ---------- Wajib login (token Sanctum) ----------
Route::middleware('auth:sanctum')->group(function () {
    Route::post('/logout', [AuthController::class, 'logout']);
    Route::get('/me', [AuthController::class, 'me']);

    // Customer
    Route::post('/checkout', CheckoutController::class);
    Route::get('/orders', [OrderController::class, 'index']);
    Route::get('/orders/{order}', [OrderController::class, 'show']);
    Route::get('/my-tickets', MyTicketController::class);

    // Admin: prefix /api/admin + wajib role admin
    Route::middleware('role:admin')->prefix('admin')->group(function () {
        Route::apiResource('events', Admin\EventController::class);
        Route::apiResource('ticket-types', Admin\TicketTypeController::class);
        Route::get('orders', [Admin\OrderController::class, 'index']);
        Route::post('checkin', Admin\CheckinController::class);
        Route::get('stats', Admin\StatsController::class);
    });
});
```

💡 **Penjelasan:**
- Check-in punya 3 syarat: tiket **ada** (404), order **lunas** (422), dan **belum pernah dipakai** (422).
  Response 422 untuk tiket yang sudah dipakai tetap menyertakan data tiket, agar petugas tahu kapan tiket itu dipakai.
- `paginate(10)` otomatis menambahkan `meta` (total, halaman sekarang, halaman terakhir) dan `links` di response Resource collection.
- `withSum('ticketTypes as tickets_sold', 'sold')` menghitung total terjual per event dengan satu query.

### 9.2 Frontend

Di terminal frontend (folder `frontend`):

```bash
npm install html5-qrcode
```

📄 `frontend/src/pages/admin/Scanner.jsx`

```jsx
import { Html5Qrcode } from 'html5-qrcode'
import { Camera, CameraOff, CircleCheck, CircleX, Keyboard, TriangleAlert } from 'lucide-react'
import { useEffect, useRef, useState } from 'react'
import PageHeader from '../../components/PageHeader'
import api from '../../lib/api'
import { formatShortDateTime } from '../../lib/format'

// Tampilan hasil scan
const resultStyles = {
  success: { box: 'border-emerald-200 bg-emerald-50', text: 'text-emerald-800', Icon: CircleCheck },
  used: { box: 'border-amber-200 bg-amber-50', text: 'text-amber-800', Icon: TriangleAlert },
  error: { box: 'border-rose-200 bg-rose-50', text: 'text-rose-800', Icon: CircleX },
}

export default function Scanner() {
  const scannerRef = useRef(null) // instance Html5Qrcode
  const busyRef = useRef(false) // cegah 1 QR terkirim berkali-kali
  const [cameraOn, setCameraOn] = useState(false)
  const [cameraError, setCameraError] = useState('')
  const [manualCode, setManualCode] = useState('')
  const [result, setResult] = useState(null)
  const [history, setHistory] = useState([])

  // Kirim kode tiket ke backend
  async function checkin(code) {
    if (busyRef.current) return
    busyRef.current = true

    try {
      const res = await api.post('/admin/checkin', { code })
      showResult({ type: 'success', message: res.data.message, ticket: res.data.data, code })
    } catch (error) {
      const data = error.response?.data
      showResult({
        // 422 + data tiket = tiket sudah pernah dipakai
        type: data?.data ? 'used' : 'error',
        message: data?.message ?? 'Gagal menghubungi server.',
        ticket: data?.data,
        code,
      })
    } finally {
      // Jeda 2,5 detik sebelum bisa scan lagi
      setTimeout(() => (busyRef.current = false), 2500)
    }
  }

  function showResult(newResult) {
    setResult(newResult)
    setHistory((prev) => [{ ...newResult, time: new Date() }, ...prev].slice(0, 8))
  }

  async function startCamera() {
    setCameraError('')
    try {
      const scanner = new Html5Qrcode('reader') // 'reader' = id elemen tempat video
      scannerRef.current = scanner
      await scanner.start(
        { facingMode: 'environment' }, // kamera belakang (di HP)
        { fps: 10, qrbox: { width: 240, height: 240 } },
        (decodedText) => checkin(decodedText), // dipanggil saat QR terbaca
        () => {}, // dipanggil tiap frame yang tidak berisi QR, diabaikan
      )
      setCameraOn(true)
    } catch {
      setCameraError('Kamera tidak bisa dibuka. Izinkan akses kamera atau gunakan input manual.')
    }
  }

  async function stopCamera() {
    const scanner = scannerRef.current
    if (scanner?.isScanning) await scanner.stop()
    scanner?.clear()
    scannerRef.current = null
    setCameraOn(false)
  }

  // Matikan kamera saat meninggalkan halaman
  useEffect(() => {
    return () => {
      const scanner = scannerRef.current
      if (scanner?.isScanning) scanner.stop().then(() => scanner.clear())
    }
  }, [])

  function handleManualSubmit(e) {
    e.preventDefault()
    if (!manualCode.trim()) return
    checkin(manualCode.trim().toUpperCase())
    setManualCode('')
  }

  const style = result ? resultStyles[result.type] : null
  const ResultIcon = style?.Icon

  return (
    <>
      <PageHeader
        title="Scan Check-in"
        description="Arahkan kamera ke QR code pada tiket pengunjung."
      />

      <div className="grid gap-6 lg:grid-cols-2">
        <div className="space-y-6">
          {/* Area kamera */}
          <div className="card overflow-hidden">
            <div className="relative aspect-square bg-slate-900">
              <div id="reader" className="h-full w-full [&_video]:h-full! [&_video]:object-cover" />
              {!cameraOn && (
                <div className="absolute inset-0 flex flex-col items-center justify-center gap-3 text-slate-400">
                  <CameraOff className="size-10" />
                  <p className="text-sm">Kamera belum aktif</p>
                </div>
              )}
            </div>
            <div className="p-4">
              {cameraOn ? (
                <button onClick={stopCamera} className="btn btn-secondary w-full">
                  <CameraOff className="size-4" /> Matikan Kamera
                </button>
              ) : (
                <button onClick={startCamera} className="btn btn-primary w-full">
                  <Camera className="size-4" /> Nyalakan Kamera
                </button>
              )}
              {cameraError && <p className="mt-2 text-xs text-rose-600">{cameraError}</p>}
            </div>
          </div>

          {/* Input manual (jika kamera tidak tersedia) */}
          <form onSubmit={handleManualSubmit} className="card p-4">
            <label htmlFor="code" className="label flex items-center gap-2">
              <Keyboard className="size-4" /> Input kode manual
            </label>
            <div className="flex gap-2">
              <input
                id="code"
                value={manualCode}
                onChange={(e) => setManualCode(e.target.value)}
                placeholder="TKT-XXXXXXXXXX"
                className="input font-mono uppercase"
              />
              <button type="submit" className="btn btn-primary">
                Cek
              </button>
            </div>
          </form>
        </div>

        <div className="space-y-6">
          {/* Hasil scan terakhir */}
          {result ? (
            <div className={`rounded-2xl border p-6 ${style.box}`}>
              <div className={`flex items-center gap-3 ${style.text}`}>
                <ResultIcon className="size-8 shrink-0" />
                <p className="text-lg font-bold">{result.message}</p>
              </div>
              {result.ticket ? (
                <dl className="mt-5 grid grid-cols-2 gap-4 text-sm">
                  <div className="col-span-2">
                    <dt className="text-slate-500">Event</dt>
                    <dd className="font-semibold text-slate-900">{result.ticket.event.title}</dd>
                  </div>
                  <div>
                    <dt className="text-slate-500">Pemegang tiket</dt>
                    <dd className="font-semibold text-slate-900">{result.ticket.holder_name}</dd>
                  </div>
                  <div>
                    <dt className="text-slate-500">Jenis tiket</dt>
                    <dd className="font-semibold text-slate-900">{result.ticket.ticket_type}</dd>
                  </div>
                  <div>
                    <dt className="text-slate-500">Kode</dt>
                    <dd className="font-mono font-semibold text-slate-900">{result.ticket.code}</dd>
                  </div>
                  <div>
                    <dt className="text-slate-500">Waktu check-in</dt>
                    <dd className="font-semibold text-slate-900">
                      {formatShortDateTime(result.ticket.checked_in_at)}
                    </dd>
                  </div>
                </dl>
              ) : (
                <p className="mt-3 font-mono text-sm text-slate-600">Kode: {result.code}</p>
              )}
            </div>
          ) : (
            <div className="card flex flex-col items-center justify-center px-6 py-16 text-center text-slate-500">
              <Camera className="mb-3 size-8 text-slate-400" />
              <p className="text-sm">Hasil scan akan tampil di sini.</p>
            </div>
          )}

          {/* Riwayat scan sesi ini */}
          {history.length > 0 && (
            <div className="card">
              <h2 className="border-b border-slate-100 px-5 py-3 text-sm font-semibold text-slate-900">
                Riwayat scan
              </h2>
              <ul className="divide-y divide-slate-100">
                {history.map((item, index) => {
                  const { Icon, text } = resultStyles[item.type]
                  return (
                    <li key={index} className="flex items-center gap-3 px-5 py-2.5 text-sm">
                      <Icon className={`size-4 shrink-0 ${text}`} />
                      <span className="font-mono text-slate-700">{item.code}</span>
                      <span className="ml-auto text-xs text-slate-400">
                        {item.time.toLocaleTimeString('id-ID')}
                      </span>
                    </li>
                  )
                })}
              </ul>
            </div>
          )}
        </div>
      </div>
    </>
  )
}
```

📄 `frontend/src/pages/admin/Orders.jsx`

```jsx
import { ChevronLeft, ChevronRight, Receipt, Search } from 'lucide-react'
import { useEffect, useState } from 'react'
import EmptyState from '../../components/EmptyState'
import PageLoader from '../../components/Loading'
import PageHeader from '../../components/PageHeader'
import StatusBadge from '../../components/StatusBadge'
import api from '../../lib/api'
import { formatRupiah, formatShortDateTime } from '../../lib/format'

const tabs = [
  { value: '', label: 'Semua' },
  { value: 'pending', label: 'Menunggu' },
  { value: 'paid', label: 'Lunas' },
  { value: 'expired', label: 'Kedaluwarsa' },
  { value: 'failed', label: 'Gagal' },
]

export default function Orders() {
  const [orders, setOrders] = useState([])
  const [meta, setMeta] = useState(null) // info pagination dari Laravel
  const [loading, setLoading] = useState(true)

  const [status, setStatus] = useState('')
  const [search, setSearch] = useState('')
  const [keyword, setKeyword] = useState('')
  const [page, setPage] = useState(1)

  useEffect(() => {
    api
      .get('/admin/orders', { params: { status, search, page } })
      .then((res) => {
        setOrders(res.data.data)
        setMeta(res.data.meta)
      })
      .finally(() => setLoading(false))
  }, [status, search, page])

  function changeStatus(value) {
    setStatus(value)
    setPage(1) // kembali ke halaman 1 setiap filter berubah
  }

  function handleSearch(e) {
    e.preventDefault()
    setSearch(keyword)
    setPage(1)
  }

  if (loading) return <PageLoader />

  return (
    <>
      <PageHeader
        title="Transaksi"
        description="Semua order yang masuk beserta status pembayarannya."
      />

      {/* Filter status + pencarian */}
      <div className="mb-4 flex flex-col gap-3 lg:flex-row lg:items-center lg:justify-between">
        <div className="flex gap-1 overflow-x-auto rounded-xl bg-slate-100 p-1">
          {tabs.map((tab) => (
            <button
              key={tab.value}
              onClick={() => changeStatus(tab.value)}
              className={`shrink-0 rounded-lg px-3 py-1.5 text-sm font-medium transition ${
                status === tab.value
                  ? 'bg-white text-slate-900 shadow-sm'
                  : 'text-slate-500 hover:text-slate-900'
              }`}
            >
              {tab.label}
            </button>
          ))}
        </div>

        <form onSubmit={handleSearch} className="flex gap-2">
          <div className="relative flex-1 lg:w-72">
            <Search className="absolute top-1/2 left-3 size-4 -translate-y-1/2 text-slate-400" />
            <input
              value={keyword}
              onChange={(e) => setKeyword(e.target.value)}
              placeholder="Kode order / nama / email"
              className="input pl-9"
            />
          </div>
          <button type="submit" className="btn btn-secondary">
            Cari
          </button>
        </form>
      </div>

      {orders.length === 0 ? (
        <EmptyState
          icon={Receipt}
          title="Tidak ada transaksi"
          description="Coba ubah filter atau kata kunci."
        />
      ) : (
        <div className="card overflow-hidden">
          <div className="overflow-x-auto">
            <table className="w-full text-left text-sm">
              <thead className="border-b border-slate-200 bg-slate-50 text-xs font-semibold text-slate-500 uppercase">
                <tr>
                  <th className="px-5 py-3">Order</th>
                  <th className="px-5 py-3">Customer</th>
                  <th className="px-5 py-3">Tiket</th>
                  <th className="px-5 py-3 text-right">Total</th>
                  <th className="px-5 py-3">Status</th>
                </tr>
              </thead>
              <tbody className="divide-y divide-slate-100">
                {orders.map((order) => (
                  <tr key={order.id} className="align-top hover:bg-slate-50/60">
                    <td className="px-5 py-3 whitespace-nowrap">
                      <p className="font-mono font-medium text-slate-900">{order.order_code}</p>
                      <p className="text-xs text-slate-500">
                        {formatShortDateTime(order.created_at)}
                      </p>
                    </td>
                    <td className="px-5 py-3">
                      <p className="font-medium text-slate-900">{order.user.name}</p>
                      <p className="text-xs text-slate-500">{order.user.email}</p>
                    </td>
                    <td className="min-w-64 px-5 py-3">
                      {order.items.map((item) => (
                        <p key={item.id} className="text-slate-600">
                          {item.qty}× {item.ticket_type.name}{' '}
                          <span className="text-xs text-slate-400">
                            · {item.ticket_type.event.title}
                          </span>
                        </p>
                      ))}
                    </td>
                    <td className="px-5 py-3 text-right font-semibold whitespace-nowrap text-slate-900 tabular-nums">
                      {formatRupiah(order.total)}
                    </td>
                    <td className="px-5 py-3">
                      <StatusBadge status={order.status} />
                    </td>
                  </tr>
                ))}
              </tbody>
            </table>
          </div>

          {/* Pagination */}
          <div className="flex items-center justify-between border-t border-slate-200 px-5 py-3 text-sm">
            <p className="text-slate-500">
              {meta.from}–{meta.to} dari {meta.total} order
            </p>
            <div className="flex gap-2">
              <button
                onClick={() => setPage(page - 1)}
                disabled={page <= 1}
                className="btn btn-secondary px-2.5 py-1.5"
              >
                <ChevronLeft className="size-4" />
              </button>
              <span className="px-2 py-1.5 text-slate-600">
                {meta.current_page} / {meta.last_page}
              </span>
              <button
                onClick={() => setPage(page + 1)}
                disabled={page >= meta.last_page}
                className="btn btn-secondary px-2.5 py-1.5"
              >
                <ChevronRight className="size-4" />
              </button>
            </div>
          </div>
        </div>
      )}
    </>
  )
}
```

📄 `frontend/src/pages/admin/Dashboard.jsx`

```jsx
import { Clock, Receipt, ScanLine, Ticket, Wallet } from 'lucide-react'
import { useEffect, useState } from 'react'
import { Link } from 'react-router'
import PageLoader from '../../components/Loading'
import PageHeader from '../../components/PageHeader'
import StatusBadge from '../../components/StatusBadge'
import api from '../../lib/api'
import { formatRupiah, formatShortDateTime } from '../../lib/format'

// Kartu angka ringkas (KPI)
function StatTile({ icon: Icon, label, value, hint }) {
  return (
    <div className="card p-5">
      <div className="flex items-center gap-2 text-sm text-slate-500">
        <Icon className="size-4" /> {label}
      </div>
      <p className="mt-2 text-2xl font-bold text-slate-900">{value}</p>
      {hint && <p className="mt-1 text-xs text-slate-500">{hint}</p>}
    </div>
  )
}

// Bar progres terjual/kuota. Warna berubah saat hampir habis & habis.
function SalesMeter({ sold, quota }) {
  const percent = quota > 0 ? Math.round((sold / quota) * 100) : 0
  const tone =
    percent >= 100
      ? { track: 'bg-rose-100', fill: 'bg-rose-500' }
      : percent >= 80
        ? { track: 'bg-amber-100', fill: 'bg-amber-500' }
        : { track: 'bg-indigo-100', fill: 'bg-indigo-500' }

  return (
    <div className="flex items-center gap-3">
      <div className={`h-2 flex-1 overflow-hidden rounded-full ${tone.track}`}>
        <div
          className={`h-full rounded-full ${tone.fill}`}
          style={{ width: `${Math.min(percent, 100)}%` }}
        />
      </div>
      <span className="w-10 text-right text-xs font-medium text-slate-600 tabular-nums">
        {percent}%
      </span>
    </div>
  )
}

export default function Dashboard() {
  const [stats, setStats] = useState(null)

  useEffect(() => {
    api.get('/admin/stats').then((res) => setStats(res.data.data))
  }, [])

  if (!stats) return <PageLoader />

  const checkinRate = stats.tickets_issued
    ? Math.round((stats.tickets_checked_in / stats.tickets_issued) * 100)
    : 0

  return (
    <>
      <PageHeader title="Dashboard" description="Ringkasan penjualan tiket dan kehadiran." />

      {/* Angka utama: total pendapatan */}
      <div className="card relative overflow-hidden bg-linear-to-br from-indigo-600 to-violet-600 p-6 text-white">
        <div className="absolute -top-16 -right-10 size-56 rounded-full bg-white/10 blur-2xl" />
        <p className="flex items-center gap-2 text-sm text-indigo-100">
          <Wallet className="size-4" /> Total pendapatan (order lunas)
        </p>
        <p className="mt-2 text-4xl font-extrabold tracking-tight sm:text-5xl">
          {formatRupiah(stats.revenue)}
        </p>
      </div>

      <div className="mt-4 grid grid-cols-2 gap-4 lg:grid-cols-4">
        <StatTile icon={Receipt} label="Order lunas" value={stats.paid_orders} />
        <StatTile icon={Clock} label="Menunggu bayar" value={stats.pending_orders} />
        <StatTile icon={Ticket} label="Tiket terbit" value={stats.tickets_issued} />
        <StatTile
          icon={ScanLine}
          label="Sudah check-in"
          value={stats.tickets_checked_in}
          hint={`${checkinRate}% dari tiket terbit`}
        />
      </div>

      <div className="mt-6 grid gap-6 lg:grid-cols-5">
        {/* Penjualan per event */}
        <section className="card lg:col-span-3">
          <div className="border-b border-slate-100 px-5 py-4">
            <h2 className="font-semibold text-slate-900">Penjualan per event</h2>
            <p className="text-xs text-slate-500">
              Terjual = tiket lunas + tiket yang sedang ditahan order pending
            </p>
          </div>
          <ul className="divide-y divide-slate-100">
            {stats.events.map((event) => (
              <li key={event.id} className="px-5 py-4">
                <div className="mb-2 flex items-baseline justify-between gap-4">
                  <p className="truncate text-sm font-medium text-slate-900">{event.title}</p>
                  <p className="shrink-0 text-xs text-slate-500 tabular-nums">
                    {event.tickets_sold} / {event.tickets_quota}
                  </p>
                </div>
                <SalesMeter sold={event.tickets_sold} quota={event.tickets_quota} />
              </li>
            ))}
          </ul>
        </section>

        {/* Order terbaru */}
        <section className="card lg:col-span-2">
          <div className="flex items-center justify-between border-b border-slate-100 px-5 py-4">
            <h2 className="font-semibold text-slate-900">Order terbaru</h2>
            <Link
              to="/admin/orders"
              className="text-xs font-semibold text-indigo-600 hover:text-indigo-700"
            >
              Lihat semua
            </Link>
          </div>
          {stats.recent_orders.length === 0 ? (
            <p className="px-5 py-8 text-center text-sm text-slate-500">Belum ada order.</p>
          ) : (
            <ul className="divide-y divide-slate-100">
              {stats.recent_orders.map((order) => (
                <li key={order.id} className="flex items-center justify-between gap-3 px-5 py-3">
                  <div className="min-w-0">
                    <p className="truncate text-sm font-medium text-slate-900">{order.user.name}</p>
                    <p className="text-xs text-slate-500">
                      {formatShortDateTime(order.created_at)}
                    </p>
                  </div>
                  <div className="text-right">
                    <p className="text-sm font-semibold text-slate-900 tabular-nums">
                      {formatRupiah(order.total)}
                    </p>
                    <StatusBadge status={order.status} />
                  </div>
                </li>
              ))}
            </ul>
          )}
        </section>
      </div>
    </>
  )
}
```

Routing **final** (route index admin kini menuju Dashboard):

📄 `frontend/src/App.jsx`

```jsx
import { Route, Routes } from 'react-router'
import ProtectedRoute from './components/ProtectedRoute'
import AdminLayout from './layouts/AdminLayout'
import MainLayout from './layouts/MainLayout'
import Dashboard from './pages/admin/Dashboard'
import EventForm from './pages/admin/EventForm'
import AdminEvents from './pages/admin/Events'
import AdminOrders from './pages/admin/Orders'
import Scanner from './pages/admin/Scanner'
import TicketTypes from './pages/admin/TicketTypes'
import Checkout from './pages/customer/Checkout'
import MyOrders from './pages/customer/MyOrders'
import MyTickets from './pages/customer/MyTickets'
import PaymentStatus from './pages/customer/PaymentStatus'
import EventDetail from './pages/EventDetail'
import Home from './pages/Home'
import Login from './pages/Login'
import NotFound from './pages/NotFound'
import Register from './pages/Register'

export default function App() {
  return (
    <Routes>
      {/* Halaman dengan Navbar */}
      <Route element={<MainLayout />}>
        {/* Publik */}
        <Route path="/" element={<Home />} />
        <Route path="/events/:slug" element={<EventDetail />} />
        <Route path="/login" element={<Login />} />
        <Route path="/register" element={<Register />} />

        {/* Wajib login */}
        <Route element={<ProtectedRoute />}>
          <Route path="/checkout" element={<Checkout />} />
          <Route path="/orders" element={<MyOrders />} />
          <Route path="/orders/:code" element={<PaymentStatus />} />
          <Route path="/my-tickets" element={<MyTickets />} />
        </Route>

        <Route path="*" element={<NotFound />} />
      </Route>

      {/* Halaman admin dengan Sidebar, wajib role admin */}
      <Route path="/admin" element={<ProtectedRoute role="admin" />}>
        <Route element={<AdminLayout />}>
          <Route index element={<Dashboard />} />
          <Route path="events" element={<AdminEvents />} />
          <Route path="events/new" element={<EventForm />} />
          <Route path="events/:id/edit" element={<EventForm />} />
          <Route path="ticket-types" element={<TicketTypes />} />
          <Route path="orders" element={<AdminOrders />} />
          <Route path="scanner" element={<Scanner />} />
        </Route>
      </Route>
    </Routes>
  )
}
```

💡 **Penjelasan:**
- `Html5Qrcode` menyalakan kamera di elemen `#reader`. Kamera hanya bisa diakses di **localhost** atau **HTTPS**.
- `busyRef` (useRef) mencegah satu QR terkirim berkali-kali, karena kamera membaca ~10 frame per detik.
  Dipakai `useRef`, bukan `useState`, karena nilainya dibaca di dalam callback kamera dan perubahannya tidak perlu me-render ulang.
- Cleanup di `useEffect` mematikan kamera saat admin meninggalkan halaman.
- Input manual adalah cadangan jika kamera rusak atau QR sulit terbaca.
- Meter penjualan berubah warna saat ≥80% (kuning) dan habis (merah), dan setiap warna selalu disertai angka.

![Dashboard admin](docs/screenshots/admin-dashboard.png)
![Scanner](docs/screenshots/admin-scanner.png)

### 🧑‍🏫 Catatan Mengajar P9

- Demo scan tanpa pengaturan jaringan: buka "Tiket Saya" di laptop, perbesar QR, lalu foto layar itu dengan HP.
  Buka halaman Scanner di laptop dan tunjukkan foto QR di HP ke webcam laptop.
- Memakai **HP sebagai scanner** butuh HTTPS dan API yang bisa dijangkau dari HP. Cara paling mudah adalah setelah
  deploy (P10, 10.5 Langkah 12). Membuka `ngrok http 5173` saja tidak cukup, karena API masih menunjuk ke
  `localhost:8000` milik laptop.
- Scan tiket yang sama dua kali untuk menunjukkan peringatan "sudah dipakai".

### ✅ Checkpoint P9

- [ ] Scan QR valid → "Check-in berhasil"; scan ulang → peringatan kuning
- [ ] Halaman Transaksi bisa difilter status, dicari, dan dipaginasi
- [ ] Dashboard menampilkan pendapatan, jumlah order, tiket, dan check-in

---

## P10 — Pengujian, Bug Fix & Deploy

### 10.1 Skenario uji end-to-end

Jalankan seluruh koleksi Postman (**Run collection**) setelah `php artisan migrate:fresh --seed`.
Isi variabel `server_key` terlebih dahulu. Koleksi menjalankan skenario lengkap:
login → checkout → webhook palsu (403) → webhook valid → order paid → tiket → check-in → check-in ulang (422)
→ CRUD admin → logout. Proyek ini lulus **29/29 assertion**.

Checklist manual di browser:

| # | Skenario | Hasil yang diharapkan |
|---|---|---|
| 1 | Beli tiket tanpa login | Diarahkan ke login, lalu kembali ke event |
| 2 | Beli melebihi sisa kuota | Tombol + berhenti di batas; API membalas 422 |
| 3 | Tutup popup Snap tanpa bayar | Halaman status "Menunggu Pembayaran" + tombol bayar ulang |
| 4 | Bayar via simulator | Status berubah sendiri menjadi lunas, email masuk |
| 5 | Biarkan order > 35 menit | Scheduler mengubahnya menjadi kedaluwarsa, kuota kembali |
| 6 | Customer membuka `/admin` | Dikembalikan ke beranda |
| 7 | Customer membuka order orang lain | 404 |
| 8 | Scan tiket dua kali | Scan kedua ditolak |
| 9 | Hapus event yang sudah punya transaksi | Ditolak dengan pesan jelas |
| 10 | Tampilan di HP (DevTools → mode responsif) | Menu hamburger, kartu tersusun satu kolom |

### 10.2 Smoke test otomatis dengan Playwright

Checklist di atas juga tersedia sebagai **tes otomatis di browser sungguhan**. Playwright membuka Chrome, mengklik
seperti pengguna, membayar lewat Midtrans Sandbox, menunggu webhook asli, lalu men-scan QR tiket dengan kamera palsu.

Pasang sekali di folder frontend (proyek ini sudah memasangnya):

```bash
cd frontend
npm install -D --save-exact @playwright/test@1.63.0
```

Playwright memakai **Google Chrome yang sudah terpasang** (`channel: 'chrome'`), jadi tidak perlu mengunduh browser.

Sebelum menjalankan tes, pastikan `php artisan serve`, `php artisan queue:work`, `npm run dev`, dan `ngrok http 8000`
sudah berjalan, serta Notification URL di dashboard Midtrans sudah diisi (P7).

```bash
cd frontend
npm run test:e2e           # window Chrome terlihat, setiap aksi diberi jeda 250 ms
npm run test:e2e:report    # laporan HTML (screenshot + trace jika ada yang gagal)
npx playwright test --ui   # mode interaktif: jalankan & amati tes satu per satu
```

Pilihan lewat environment variable (contoh PowerShell: `$env:E2E_HEADLESS=1; npm run test:e2e`):

| Variabel | Fungsi |
|---|---|
| `E2E_HEADLESS=1` | Tanpa window browser (lebih cepat, cocok untuk CI) |
| `E2E_SLOWMO=0` | Hilangkan jeda antar aksi |
| `E2E_WEBHOOK=simulate` | Tanpa ngrok: webhook diganti `php artisan midtrans:simulate` |
| `E2E_BASE_URL=https://...` | Menguji alamat lain, mis. server hasil deploy (default `http://localhost:5173`) |
| `E2E_REMOTE=1` | Menguji server hasil deploy: langkah yang butuh `php artisan` lokal dilewati (10.5 Langkah 12) |
| `E2E_ADMIN_PASSWORD=...` | Password `admin@tiket.test` jika sudah diganti (default `password`) |

Skenario yang diuji (berurutan, ±5 menit):

| # | Skenario | Yang diperiksa |
|---|---|---|
| 1 | Beranda & pencarian | Event tayang tampil, event draft tersembunyi, hasil cari & hasil kosong |
| 2 | Detail event | Tombol + berhenti di sisa kuota, beli tanpa login → halaman login |
| 3 | Halaman tidak ditemukan | Slug salah, route acak, `/my-tickets` tanpa login |
| 4 | Register & login | Pesan validasi, daftar akun baru, logout, password salah, login |
| 5 | **Checkout + Midtrans** | Popup Snap → VA BCA → bayar di simulator → webhook asli → "Pembayaran Berhasil" + 2 kode tiket |
| 6 | Pesanan & Tiket Saya | Status "Lunas", 2 QR code, popup QR besar |
| 7 | Order pending → kedaluwarsa | Tutup popup, kuota tertahan, **bayar ulang**, expire, kuota kembali |
| 8 | Hak akses | Customer tidak bisa membuka `/admin`, logout |
| 9 | Dashboard admin | KPI dan daftar penjualan tampil |
| 10 | CRUD event & jenis tiket | Validasi, upload banner, tambah/ubah/hapus, draft hilang dari publik, event bertransaksi tidak bisa dihapus |
| 11 | Transaksi | Pencarian email customer, filter Lunas & Kedaluwarsa |
| 12 | **Scan QR dengan kamera** | Kamera palsu menayangkan QR tiket → "Check-in berhasil" |
| 13 | Check-in manual | Berhasil, sudah dipakai, tidak ditemukan |
| 14 | Tiket Saya setelah check-in | Kedua tiket menampilkan waktu check-in |
| 15 | Tampilan mobile | Menu hamburger |

📄 `frontend/playwright.config.js`

```js
import { defineConfig } from '@playwright/test'

/**
 * Konfigurasi smoke test end-to-end (Playwright).
 * Server dev harus sudah berjalan: php artisan serve, queue:work, npm run dev,
 * dan ngrok (untuk webhook Midtrans asli). Jalankan: npm run test:e2e
 * Untuk menguji server hasil deploy, lihat variabel E2E_* di e2e/smoke.spec.js.
 */
export default defineConfig({
  testDir: './e2e',
  timeout: 120_000, // per tes; tes pembayaran menambah waktunya sendiri
  expect: { timeout: 15_000 },
  workers: 1, // tes saling bergantung (customer -> admin), jadi berjalan berurutan
  reporter: [['list'], ['html', { open: 'never' }]],
  use: {
    baseURL: process.env.E2E_BASE_URL ?? 'http://localhost:5173',
    channel: 'chrome', // pakai Google Chrome yang sudah terpasang (tanpa unduh browser)
    headless: process.env.E2E_HEADLESS === '1', // default: window browser terlihat
    launchOptions: { slowMo: Number(process.env.E2E_SLOWMO ?? 250) }, // jeda antar aksi (ms)
    viewport: { width: 1280, height: 800 },
    locale: 'id-ID',
    timezoneId: 'Asia/Jakarta',
    screenshot: 'only-on-failure',
    trace: 'retain-on-failure',
  },
})
```

📄 `frontend/e2e/helpers.js`

```js
import { execFileSync } from 'node:child_process'
import path from 'node:path'
import { fileURLToPath } from 'node:url'
import { expect } from '@playwright/test'

const BACKEND_DIR = path.resolve(path.dirname(fileURLToPath(import.meta.url)), '../../backend')

// Jalankan perintah artisan di folder backend, mis. artisan('midtrans:simulate', code, 'expire')
export function artisan(...args) {
  return execFileSync('php', ['artisan', ...args], { cwd: BACKEND_DIR, encoding: 'utf8' })
}

export async function login(page, email, password = 'password') {
  await page.goto('/login')
  await page.locator('#email').fill(email)
  await page.locator('#password').fill(password)
  await page.getByRole('button', { name: 'Masuk', exact: true }).click()
}

export async function logout(page) {
  await page.locator('button[title="Keluar"]:visible').click()
  await expect(page).toHaveURL(/\/login$/)
}

// Kartu jenis tiket di halaman Detail Event, mis. ticketCard(page, 'Reguler')
export function ticketCard(page, name) {
  return page
    .locator('aside .rounded-xl.border')
    .filter({ has: page.getByText(name, { exact: true }) })
}

// Baca angka "Sisa N" pada kartu jenis tiket
export async function remainingOf(card) {
  const text = await card.getByText(/^Sisa \d+$/).innerText()
  return Number(text.replace('Sisa ', ''))
}

// Popup Snap Midtrans dirender di dalam iframe #snap-midtrans
export const snapFrame = (page) => page.frameLocator('#snap-midtrans')

// Pilih BCA Virtual Account di popup Snap, lalu ambil nomor VA dan kode order
export async function chooseBcaVa(page) {
  const snap = snapFrame(page)
  await snap.getByText('Virtual account', { exact: true }).click()
  await snap.locator('a[href="#/bank-transfer/bca-va"]').click()

  const vaNumber = snap.getByText(/^\d{15,}$/).first()
  await expect(vaNumber).toBeVisible({ timeout: 30_000 })
  const orderText = await snap
    .getByText(/INV-\d{8}-[A-Z0-9]{6}/)
    .first()
    .innerText()

  return {
    va: (await vaNumber.innerText()).trim(),
    orderCode: orderText.match(/INV-\d{8}-[A-Z0-9]{6}/)[0],
  }
}

// Bayar nomor VA di Midtrans Payment Simulator (dibuka di tab baru)
export async function payBcaVaInSimulator(context, va) {
  const sim = await context.newPage()
  await sim.goto('https://simulator.sandbox.midtrans.com/bca/va/index')
  await sim.locator('input[name=va_number]').fill(va)
  await sim.locator('input[value=Inquire]').click()
  await sim.locator('input[value=Pay]').click()
  await expect(sim.getByText('Simulated payment is successful.')).toBeVisible()
  await sim.close()
}
```

📄 `frontend/e2e/smoke.spec.js`

```js
import fs from 'node:fs'
import { chromium, expect, test } from '@playwright/test'
import {
  artisan,
  chooseBcaVa,
  login,
  logout,
  payBcaVaInSimulator,
  remainingOf,
  snapFrame,
  ticketCard,
} from './helpers'

/**
 * Smoke test seluruh skenario aplikasi di browser.
 * Tes berjalan BERURUTAN dan saling berbagi data: customer baru membeli tiket,
 * lalu admin men-scan tiket tersebut.
 *
 * Webhook: secara default menunggu notifikasi ASLI dari Midtrans (lewat ngrok).
 * Tanpa ngrok, jalankan dengan E2E_WEBHOOK=simulate (memakai php artisan midtrans:simulate).
 *
 * Menguji server hasil deploy (VPS): E2E_BASE_URL=https://domain-anda E2E_REMOTE=1
 * E2E_ADMIN_PASSWORD=... (php artisan tidak bisa dipanggil dari laptop, jadi langkah
 * yang memakainya dilewati).
 */
test.describe.configure({ mode: 'serial' })

const run = Date.now().toString(36) // pembeda data antar-run
const customer = { name: 'Siti E2E', email: `e2e-${run}@tiket.test`, password: 'rahasia123' }
const eventTitle = `E2E Konser Akustik ${run}`
const simulateWebhook = process.env.E2E_WEBHOOK === 'simulate'
const remote = process.env.E2E_REMOTE === '1'
const adminPassword = process.env.E2E_ADMIN_PASSWORD ?? 'password'

if (remote && simulateWebhook) {
  throw new Error(
    'E2E_WEBHOOK=simulate butuh php artisan lokal, tidak bisa dipakai dengan E2E_REMOTE=1',
  )
}

// Data yang dibagikan antar-tes
const paidOrder = { code: '', tickets: [] }
let expiredOrderCode = ''
let qrVideoPath = ''

test.describe('Publik', () => {
  test('beranda menampilkan event tayang dan pencarian', async ({ page }) => {
    await page.goto('/')
    await expect(page.getByRole('heading', { name: 'Event Mendatang' })).toBeVisible()

    const cards = page.locator('a[href^="/events/"]')
    await expect(cards.first()).toBeVisible()
    expect(await cards.count()).toBeGreaterThanOrEqual(4)
    await expect(page.getByText('Stand Up Comedy Night')).toBeVisible()
    // Event berstatus draft tidak boleh tampil di publik
    await expect(page.getByText('Pameran Seni Rupa Nusantara')).toHaveCount(0)

    await page.getByPlaceholder('Cari nama event atau kota...').fill('comedy')
    await page.getByRole('button', { name: 'Cari' }).click()
    await expect(page.getByRole('heading', { name: 'Hasil pencarian "comedy"' })).toBeVisible()
    await expect(cards).toHaveCount(1)

    await page.getByPlaceholder('Cari nama event atau kota...').fill('tidak-ada-event-ini')
    await page.getByRole('button', { name: 'Cari' }).click()
    await expect(page.getByText('Event tidak ditemukan')).toBeVisible()
  })

  test('detail event, batas jumlah tiket, dan wajib login untuk membeli', async ({ page }) => {
    await page.goto('/events/stand-up-comedy-night')
    await expect(page.getByRole('heading', { level: 1 })).toHaveText('Stand Up Comedy Night')

    const buy = page.getByRole('button', { name: 'Masuk untuk Membeli' })
    await expect(buy).toBeDisabled() // belum memilih tiket

    // Tombol + berhenti di batas sisa kuota (maksimal 10 per jenis tiket)
    const card = ticketCard(page, 'Front Row')
    const remaining = await remainingOf(card)
    const max = Math.min(remaining, 10)
    const plus = card.locator('button').last()
    for (let i = 0; i < max; i++) await plus.click()
    await expect(card.locator('span.tabular-nums')).toHaveText(String(max))
    await expect(plus).toBeDisabled()

    await buy.click()
    await expect(page).toHaveURL(/\/login$/)
  })

  test('halaman tidak ditemukan dan route yang wajib login', async ({ page }) => {
    await page.goto('/events/slug-yang-tidak-ada')
    await expect(page.getByText('Event tidak ditemukan')).toBeVisible()

    await page.goto('/halaman-acak')
    await expect(page.getByText('Halaman tidak ditemukan')).toBeVisible()

    await page.goto('/my-tickets')
    await expect(page).toHaveURL(/\/login$/)
  })
})

test.describe('Autentikasi', () => {
  test('validasi register, daftar akun baru, logout, dan login', async ({ page }) => {
    await page.goto('/register')
    await page.getByRole('button', { name: 'Daftar' }).click()
    await expect(page.getByText('Nama wajib diisi.')).toBeVisible()
    await expect(page.getByText('Email wajib diisi.')).toBeVisible()
    await expect(page.getByText('Password wajib diisi.')).toBeVisible()

    await page.locator('#name').fill(customer.name)
    await page.locator('#email').fill(customer.email)
    await page.locator('#password').fill(customer.password)
    await page.locator('#password_confirmation').fill(customer.password)
    await page.getByRole('button', { name: 'Daftar' }).click()
    await expect(page).toHaveURL('/')
    await expect(page.getByText(customer.name)).toBeVisible()

    await logout(page)

    await login(page, customer.email, 'password-salah')
    await expect(page.getByText('Email atau password salah.')).toBeVisible()

    await login(page, customer.email, customer.password)
    await expect(page).toHaveURL('/')
    await expect(page.getByRole('link', { name: 'Tiket Saya' })).toBeVisible()
  })
})

test.describe('Customer', () => {
  test.beforeEach(async ({ page }) => {
    await login(page, customer.email, customer.password)
    await expect(page).toHaveURL('/')
  })

  test('checkout, bayar VA BCA di Midtrans Sandbox, webhook menerbitkan tiket', async ({
    page,
    context,
  }) => {
    test.setTimeout(240_000)

    await page.goto('/events/tech-conference-indonesia')
    const plus = ticketCard(page, 'Student').locator('button').last()
    await plus.click()
    await plus.click()
    await page.getByRole('button', { name: 'Beli Tiket' }).click()

    // Halaman Checkout
    await expect(page).toHaveURL(/\/checkout$/)
    await expect(page.getByText(customer.email)).toBeVisible()
    await expect(page.getByText('Total bayar').locator('..')).toContainText(/Rp\s?200\.000/)
    await page.getByRole('button', { name: 'Bayar Sekarang' }).click()

    // Popup Snap: pilih BCA Virtual Account, lalu bayar di simulator
    await expect(page.locator('#snap-midtrans')).toBeVisible({ timeout: 30_000 })
    const { va, orderCode } = await chooseBcaVa(page)
    paidOrder.code = orderCode
    await payBcaVaInSimulator(context, va)

    if (simulateWebhook) artisan('midtrans:simulate', orderCode, 'settlement')

    // Snap mendeteksi pembayaran, menutup popup, lalu onSuccess mengarahkan ke halaman status
    await expect(snapFrame(page).getByText('Payment successful')).toBeVisible({ timeout: 90_000 })
    await expect(page).toHaveURL(`/orders/${orderCode}`, { timeout: 15_000 })

    // Status LUNAS berasal dari webhook (bukan dari callback onSuccess)
    await expect(
      page.getByRole('heading', { name: 'Pembayaran Berhasil' }),
      'Webhook belum masuk: cek ngrok & Notification URL, atau jalankan dengan E2E_WEBHOOK=simulate',
    ).toBeVisible({ timeout: 60_000 })
    await expect(page.getByText('Lunas')).toBeVisible()

    const codes = page.getByText(/^TKT-[A-Z0-9]{10} · Student$/)
    await expect(codes).toHaveCount(2)
    paidOrder.tickets = (await codes.allInnerTexts()).map((text) => text.split(' · ')[0])
  })

  test('Pesanan Saya dan Tiket Saya dengan QR code', async ({ page }, testInfo) => {
    await page.goto('/orders')
    const row = page.locator('a', { hasText: paidOrder.code })
    await expect(row).toContainText('Lunas')
    await expect(row).toContainText('2× Student')

    await page.getByRole('link', { name: 'Tiket Saya' }).click()
    await expect(page.locator('button[title="Perbesar QR"] svg')).toHaveCount(2)
    for (const code of paidOrder.tickets) await expect(page.getByText(code)).toBeVisible()

    // Perbesar QR tiket pertama
    await page.locator('button[title="Perbesar QR"]', { hasText: paidOrder.tickets[0] }).click()
    const modal = page.locator('.fixed.inset-0')
    await expect(modal.locator('svg').first()).toBeVisible()
    await expect(modal).toContainText(paidOrder.tickets[0])

    // Simpan tampilan QR sebagai "video kamera palsu" untuk tes scanner admin
    // (bingkai 960x720 berpusat di QR, dibatasi agar tetap di dalam viewport 1280x800)
    const box = await modal.locator('.rounded-2xl svg').boundingBox()
    const clamp = (value, max) => Math.min(Math.max(0, value), max)
    const clip = {
      x: clamp(box.x + box.width / 2 - 480, 1280 - 960),
      y: clamp(box.y + box.height / 2 - 360, 800 - 720),
      width: 960,
      height: 720,
    }
    qrVideoPath = testInfo.outputPath('qr-tiket.mjpeg')
    fs.writeFileSync(qrVideoPath, await page.screenshot({ type: 'jpeg', quality: 90, clip }))

    await modal.locator('button').first().click() // tombol X
    await expect(modal).toHaveCount(0)
  })

  test('order pending menahan kuota, bayar ulang, lalu kedaluwarsa', async ({ page }) => {
    await page.goto('/events/stand-up-comedy-night')
    const card = ticketCard(page, 'Reguler')
    const before = await remainingOf(card)
    await card.locator('button').last().click()
    await page.getByRole('button', { name: 'Beli Tiket' }).click()
    await page.getByRole('button', { name: 'Bayar Sekarang' }).click()

    // Customer menutup popup tanpa memilih metode -> onClose -> halaman status
    await expect(page.locator('#snap-midtrans')).toBeVisible({ timeout: 30_000 })
    await snapFrame(page).locator('.close-snap-button').click()
    await expect(page).toHaveURL(/\/orders\/INV-/)
    expiredOrderCode = page.url().split('/orders/')[1]

    await expect(page.getByRole('heading', { name: 'Menunggu Pembayaran' })).toBeVisible()
    await expect(page.getByText(/^\d{2}:\d{2}$/)).toBeVisible() // hitung mundur

    // Bayar ulang: popup terbuka lagi dengan Snap token yang sama
    await page.getByRole('button', { name: 'Bayar Sekarang' }).click()
    await expect(snapFrame(page).getByText(expiredOrderCode)).toBeVisible({ timeout: 30_000 })
    await snapFrame(page).locator('.close-snap-button').click()
    await expect(page.locator('#snap-midtrans')).toBeHidden()

    // Kuota ditahan selama order pending
    await page.goto('/events/stand-up-comedy-night')
    expect(await remainingOf(ticketCard(page, 'Reguler'))).toBe(before - 1)

    if (remote) {
      // Server hasil deploy: order dibiarkan pending, scheduler orders:expire
      // yang akan membatalkannya ±35 menit lagi.
      test.info().annotations.push({ type: 'pending', description: expiredOrderCode })
      return
    }

    // Popup ditutup tanpa memilih metode = Midtrans tidak akan mengirim webhook.
    // Di aplikasi asli tugas ini dilakukan scheduler orders:expire setelah 35 menit;
    // di sini dipercepat dengan notifikasi "expire" yang bertanda tangan sah.
    await page.goto(`/orders/${expiredOrderCode}`)
    artisan('midtrans:simulate', expiredOrderCode, 'expire')
    await expect(page.getByRole('heading', { name: 'Order Kedaluwarsa' })).toBeVisible()

    // Kuota dikembalikan
    await page.goto('/events/stand-up-comedy-night')
    expect(await remainingOf(ticketCard(page, 'Reguler'))).toBe(before)
  })

  test('customer tidak bisa membuka halaman admin', async ({ page }) => {
    await expect(page.getByRole('link', { name: 'Admin' })).toHaveCount(0)
    await page.goto('/admin')
    await expect(page).toHaveURL('/')

    await logout(page)
    await page.goto('/orders')
    await expect(page).toHaveURL(/\/login$/)
  })
})

test.describe('Admin', () => {
  test.beforeEach(async ({ page }) => {
    await login(page, 'admin@tiket.test', adminPassword)
    await expect(page).toHaveURL('/admin')
  })

  test('dashboard menampilkan ringkasan penjualan', async ({ page }) => {
    await expect(page.getByText('Total pendapatan (order lunas)')).toBeVisible()
    for (const label of ['Order lunas', 'Menunggu bayar', 'Tiket terbit', 'Sudah check-in']) {
      await expect(page.getByText(label, { exact: true })).toBeVisible()
    }
    await expect(page.getByRole('heading', { name: 'Penjualan per event' })).toBeVisible()
    await expect(page.getByRole('heading', { name: 'Order terbaru' })).toBeVisible()
  })

  test('kelola event dan jenis tiket (tambah, ubah, hapus)', async ({ page }) => {
    // Banner: pakai screenshot hero beranda sebagai gambar JPG
    await page.goto('/')
    const banner = await page.locator('section').first().screenshot({ type: 'jpeg', quality: 80 })

    await page.goto('/admin/events')
    await page.getByRole('link', { name: 'Tambah Event' }).click()

    // Validasi Form Request
    await page.getByRole('button', { name: 'Simpan & Atur Tiket' }).click()
    await expect(page.getByText('Judul wajib diisi.')).toBeVisible()
    await expect(page.getByText('Lokasi wajib diisi.')).toBeVisible()

    await page.locator('#title').fill(eventTitle)
    await page.locator('#venue').fill('Taman Budaya, Yogyakarta')
    await page.locator('#start_at').fill('2026-12-20T19:00')
    await page.locator('#description').fill('Konser akustik santai hasil smoke test.')
    await page.locator('input[type=file]').setInputFiles({
      name: 'banner.jpg',
      mimeType: 'image/jpeg',
      buffer: banner,
    })
    await expect(page.getByAltText('Pratinjau banner')).toBeVisible()
    await page.locator('#status').selectOption('published')
    await page.getByRole('button', { name: 'Simpan & Atur Tiket' }).click()

    // Setelah simpan, langsung diarahkan ke halaman jenis tiket event tersebut
    await expect(page).toHaveURL(/\/admin\/ticket-types\?event_id=\d+$/)
    await expect(page.locator('#event option:checked')).toHaveText(eventTitle)

    await page.getByRole('button', { name: 'Tambah' }).click()
    await expect(page.getByText('Nama wajib diisi.')).toBeVisible()

    await page.locator('#name').fill('Reguler')
    await page.locator('#price').fill('50000')
    await page.locator('#quota').fill('10')
    await page.getByRole('button', { name: 'Tambah' }).click()
    await expect(page.getByText('Jenis tiket berhasil ditambahkan.')).toBeVisible()
    const row = page.locator('tbody tr', { hasText: 'Reguler' })
    await expect(row).toContainText(/Rp\s?50\.000/)

    await row.getByTitle('Ubah').click()
    await page.locator('#quota').fill('20')
    await page.getByRole('button', { name: 'Simpan' }).click()
    await expect(page.getByText('Jenis tiket berhasil diubah.')).toBeVisible()
    await expect(row.locator('td').nth(2)).toHaveText('20')

    // Event tayang muncul di halaman publik, lengkap dengan banner
    await page.goto(`/?search=${encodeURIComponent(eventTitle)}`)
    const publicCard = page.locator('a[href^="/events/"]', { hasText: eventTitle })
    await expect(publicCard).toBeVisible()
    await expect(publicCard.locator('img')).toHaveAttribute('src', /\/storage\/banners\//)

    // Ubah status menjadi Draft -> hilang dari publik
    await page.goto('/admin/events')
    await page.locator('tr', { hasText: eventTitle }).getByTitle('Ubah').click()
    await expect(page.locator('#title')).toHaveValue(eventTitle)
    await page.locator('#status').selectOption('draft')
    await page.getByRole('button', { name: 'Simpan Perubahan' }).click()
    await expect(page).toHaveURL('/admin/events')
    await expect(page.locator('tr', { hasText: eventTitle })).toContainText('Draft')

    await page.goto(`/?search=${encodeURIComponent(eventTitle)}`)
    await expect(page.getByText('Event tidak ditemukan')).toBeVisible()

    // Hapus jenis tiket, lalu hapus event
    page.on('dialog', (dialog) => dialog.accept()) // konfirmasi "Hapus ...?"
    await page.goto('/admin/events')
    await page.locator('tr', { hasText: eventTitle }).getByTitle('Jenis tiket').click()
    await page.locator('tbody tr', { hasText: 'Reguler' }).getByTitle('Hapus').click()
    await expect(page.getByText('Jenis tiket berhasil dihapus.')).toBeVisible()
    await expect(page.getByText('Belum ada jenis tiket')).toBeVisible()

    await page.goto('/admin/events')
    await page.locator('tr', { hasText: eventTitle }).getByTitle('Hapus').click()
    await expect(page.getByText('Event berhasil dihapus.')).toBeVisible()
    await expect(page.locator('tr', { hasText: eventTitle })).toHaveCount(0)

    // Event yang sudah punya transaksi tidak boleh dihapus
    await page.locator('tr', { hasText: 'Tech Conference Indonesia' }).getByTitle('Hapus').click()
    await expect(page.getByText(/Event sudah memiliki transaksi/)).toBeVisible()
    await expect(page.locator('tr', { hasText: 'Tech Conference Indonesia' })).toHaveCount(1)
  })

  test('transaksi: filter status dan pencarian', async ({ page }) => {
    await page.getByRole('link', { name: 'Transaksi' }).click()
    await page.getByPlaceholder('Kode order / nama / email').fill(customer.email)
    await page.getByRole('button', { name: 'Cari' }).click()
    await expect(page.locator('tbody tr')).toHaveCount(2)
    await expect(page.getByText(paidOrder.code)).toBeVisible()
    await expect(page.getByText(expiredOrderCode)).toBeVisible()

    await page.getByRole('button', { name: 'Lunas', exact: true }).click()
    await expect(page.locator('tbody tr')).toHaveCount(1)
    await expect(page.locator('tbody tr')).toContainText(paidOrder.code)

    // Di server hasil deploy, order kedua masih pending (lihat tes sebelumnya)
    await page
      .getByRole('button', { name: remote ? 'Menunggu' : 'Kedaluwarsa', exact: true })
      .click()
    await expect(page.locator('tbody tr')).toHaveCount(1)
    await expect(page.locator('tbody tr')).toContainText(expiredOrderCode)
  })

  test('scan QR tiket dengan kamera', async () => {
    // Browser khusus dengan kamera palsu yang "merekam" gambar QR tiket pertama
    const browser = await chromium.launch({
      channel: 'chrome',
      headless: process.env.E2E_HEADLESS === '1',
      slowMo: Number(process.env.E2E_SLOWMO ?? 250),
      args: [
        '--use-fake-ui-for-media-stream',
        '--use-fake-device-for-media-stream',
        `--use-file-for-fake-video-capture=${qrVideoPath}`,
      ],
    })
    const context = await browser.newContext({
      baseURL: process.env.E2E_BASE_URL ?? 'http://localhost:5173',
      viewport: { width: 1280, height: 800 },
      permissions: ['camera'],
    })
    const page = await context.newPage()

    try {
      await login(page, 'admin@tiket.test', adminPassword)
      await page.getByRole('link', { name: 'Scan Check-in' }).click()
      await page.getByRole('button', { name: 'Nyalakan Kamera' }).click()
      await expect(page.getByRole('button', { name: 'Matikan Kamera' })).toBeVisible()

      await expect(page.getByText('Check-in berhasil.')).toBeVisible({ timeout: 20_000 })
      await expect(page.locator('dd', { hasText: paidOrder.tickets[0] })).toBeVisible()
      await expect(page.getByText(customer.name)).toBeVisible()

      await page.getByRole('button', { name: 'Matikan Kamera' }).click()
      await expect(page.getByText('Kamera belum aktif')).toBeVisible()
    } finally {
      await browser.close()
    }
  })

  test('check-in manual: berhasil, sudah dipakai, dan tidak ditemukan', async ({ page }) => {
    await page.getByRole('link', { name: 'Scan Check-in' }).click()
    const input = page.locator('#code')
    const check = page.getByRole('button', { name: 'Cek' })
    const cooldown = () => page.waitForTimeout(2600) // scanner menolak scan < 2,5 detik

    await input.fill(paidOrder.tickets[1].toLowerCase()) // huruf kecil otomatis dibesarkan
    await check.click()
    await expect(page.getByText('Check-in berhasil.')).toBeVisible()

    await cooldown()
    await input.fill(paidOrder.tickets[1])
    await check.click()
    await expect(page.getByText(/^Tiket sudah dipakai check-in pada/)).toBeVisible()

    await cooldown()
    await input.fill(paidOrder.tickets[0]) // sudah di-scan kamera pada tes sebelumnya
    await check.click()
    await expect(page.locator('dd', { hasText: paidOrder.tickets[0] })).toBeVisible()
    await expect(page.getByText(/^Tiket sudah dipakai check-in pada/)).toBeVisible()

    await cooldown()
    await input.fill('TKT-TIDAKADA00')
    await check.click()
    await expect(page.getByText('Tiket tidak ditemukan.')).toBeVisible()

    await expect(page.getByRole('heading', { name: 'Riwayat scan' })).toBeVisible()
    await expect(page.locator('li', { hasText: 'TKT-TIDAKADA00' })).toBeVisible()
  })
})

test.describe('Setelah check-in', () => {
  test('Tiket Saya menampilkan status check-in', async ({ page }) => {
    await login(page, customer.email, customer.password)
    await expect(page).toHaveURL('/')
    await page.goto('/my-tickets')
    await expect(page.getByText(/Check-in \d{1,2} \w{3} \d{4}/)).toHaveCount(2)
  })

  test('tampilan mobile: menu navigasi', async ({ page }) => {
    await page.setViewportSize({ width: 390, height: 844 })
    await page.goto('/')
    await expect(page.getByRole('link', { name: 'Masuk' })).toBeHidden()

    await page.locator('header nav button').click() // tombol menu (hamburger)
    await expect(page.getByRole('link', { name: 'Jelajahi Event' })).toBeVisible()
    await expect(page.getByRole('link', { name: 'Masuk' })).toBeVisible()
    await expect(page.getByRole('link', { name: 'Daftar' })).toBeVisible()

    await page.getByRole('link', { name: 'Masuk' }).click()
    await expect(page).toHaveURL('/login')
  })
})
```

💡 **Penjelasan:**
- `test.describe.configure({ mode: 'serial' })`: tes berjalan berurutan dan berbagi data. Customer yang mendaftar
  di tes 4 membeli tiket di tes 5, lalu tiketnya di-scan admin di tes 12.
- Setiap run mendaftarkan customer baru `e2e-xxxx@tiket.test`, sehingga tidak bentrok dengan data lama. Event uji
  dihapus lagi di akhir tes. Order uji (1 lunas, 1 kedaluwarsa) tetap tersimpan sebagai riwayat.
- Popup Snap berada di dalam **iframe** `#snap-midtrans`, jadi elemennya dicari dengan `page.frameLocator()`.
- Setelah VA dibayar di simulator, Snap sendiri yang mendeteksi pembayaran (±30 detik), menampilkan
  "Payment successful", lalu memanggil `onSuccess`. Status **Lunas** tetap ditunggu dari webhook, bukan dari callback.
- Order yang popup-nya ditutup tanpa memilih metode tidak pernah tercatat di Midtrans, jadi tidak ada webhook `expire`.
  Di aplikasi asli, tugas ini dikerjakan scheduler `orders:expire`. Tes mempercepatnya dengan `midtrans:simulate`.
- **Kamera palsu:** tes menyimpan screenshot QR sebagai file `.mjpeg`, lalu membuka Chrome dengan flag
  `--use-file-for-fake-video-capture`. Chrome memakai gambar itu sebagai "video kamera", dan `html5-qrcode`
  membacanya seperti QR sungguhan.

### 🧑‍🏫 Catatan Mengajar 10.2

- Smoke test ini menemukan **2 bug nyata** yang lolos dari uji manual. Keduanya sudah diperbaiki dan bagus untuk diskusi:
  1. Tombol **Bayar Sekarang** di halaman status tidak membuka popup. `payWithSnap(token)` tanpa callback mengirim
     `{ onSuccess: undefined, ... }` ke Snap, dan Snap menolaknya (`onSuccess should be of type function`).
     Lolos dari uji manual karena saat itu tidak ada yang menutup popup lalu mencoba bayar ulang.
  2. Mengubah status event menjadi Draft **tidak tersimpan**. `useEffect` di `EventForm` berjalan dua kali (StrictMode),
     sehingga respons kedua yang datang belakangan menimpa isian admin. Playwright mengisi form lebih cepat daripada
     manusia, sehingga race condition ini muncul. Solusinya flag `active` + cleanup (lihat P4).
- Buat selector dengan merekam klik: `npx playwright codegen http://localhost:5173`.
- Jika tes gagal, buka trace-nya: `npx playwright show-trace test-results/<nama-tes>/trace.zip`. Isinya screenshot
  per langkah, request jaringan, dan console.

### 10.3 Bug yang sering ditemui siswa

| Gejala | Penyebab & solusi |
|---|---|
| `SQLSTATE[HY000] [2002]` | MySQL belum jalan → Laragon **Start All** |
| `Route [login] not defined` | Header `Accept: application/json` tidak dikirim / lupa `redirectGuestsTo` |
| Error CORS di browser | Laravel mati atau `VITE_API_URL` salah. Di produksi, frontend & API satu domain (10.5) sehingga CORS tidak diperlukan |
| Gambar banner 404 | Lupa `php artisan storage:link`, atau `APP_URL` tidak sama dengan alamat server |
| Upload saat edit tidak tersimpan | Memakai `PUT` → gunakan `POST` + `_method=PUT` |
| Popup Snap tidak muncul | `VITE_MIDTRANS_CLIENT_KEY` kosong/salah atau Vite belum di-restart |
| Midtrans 401 saat minta token | Server Key salah, atau `MIDTRANS_IS_PRODUCTION` tidak cocok dengan jenis key |
| Midtrans 400 `gross_amount` | Total tidak sama dengan jumlah `price × quantity` |
| `ERR_NGROK_121` (agent version too old) | ngrok bawaan Laragon terlalu lama → `ngrok update` atau unduh dari ngrok.com/download |
| Webhook tidak pernah masuk | ngrok mati / URL berubah / Notification URL belum disimpan / server Laravel mati |
| Webhook 403 terus | Server Key berbeda, atau `gross_amount` diubah (di-cast) sebelum menghitung signature |
| Status macet `pending` | Webhook bermasalah → cek inspector ngrok, log Laravel, atau pakai `midtrans:simulate` |
| Email tidak terkirim | `php artisan queue:work` tidak berjalan; cek tabel `failed_jobs` dan kredensial Mailtrap |
| Worker menampilkan `FAIL` dengan pesan `Connection to "sandbox.smtp.mailtrap.io:2525" has been closed unexpectedly` | Koneksi SMTP lama diputus Mailtrap. Email dicoba ulang otomatis (`$tries` di Mailable); cukup tunggu `DONE` berikutnya |
| Perubahan kode Mailable/Service tidak berpengaruh ke email | Worker menyimpan kode lama di memori → hentikan lalu jalankan ulang `queue:work` (atau `php artisan queue:restart`) |
| Perubahan `.env` tidak terbaca | `php artisan config:clear` (backend) / restart `npm run dev` (frontend) |
| Jam selisih 7 jam | `timezone` belum `Asia/Jakarta` |
| Kamera tidak menyala | Izin kamera ditolak / bukan localhost atau HTTPS → gunakan input manual |
| Error `onSuccess should be of type function` | Callback Snap bernilai `undefined` → kirim hanya callback yang ada (lihat `lib/midtrans.js`) |
| `failed_jobs` berisi `getaddrinfo for sandbox.smtp.mailtrap.io failed` | Internet/DNS sempat putus saat email dikirim → setelah koneksi pulih jalankan `php artisan queue:retry all` |
| Playwright: `Chromium distribution 'chrome' is not found` | Google Chrome belum terpasang → pasang Chrome, atau `npx playwright install chromium` lalu hapus `channel: 'chrome'` |
| Playwright: tes Checkout gagal di "Webhook belum masuk" | ngrok mati / Notification URL salah → perbaiki, atau jalankan dengan `E2E_WEBHOOK=simulate` |

### 10.4 Build frontend

```bash
cd frontend
npm run lint
npm run build      # hasil di folder dist/
npm run preview    # mencoba hasil build secara lokal
```

> Peringatan *"Some chunks are larger than 500 kB"* bukan error. Itu karena library scanner cukup besar.
> Sebagai latihan lanjutan, halaman Scanner bisa di-*lazy load* dengan `React.lazy()`.

### 10.5 Deploy ke VPS

Targetnya: aplikasi online di **satu VPS** dengan **satu domain**.

- `https://tiket.domainanda.com` → halaman React
- `https://tiket.domainanda.com/api/...` → API Laravel

Karena frontend dan API berada di domain yang sama, browser tidak memerlukan izin CORS.

```mermaid
flowchart LR
    subgraph VPS [VPS Ubuntu 26.04]
        N[Nginx] -->|"/ dan /assets"| F[frontend/dist<br/>file statis React]
        N -->|"/api dan /storage"| P[PHP-FPM<br/>Laravel]
        P --> DB[(MySQL)]
        W[Supervisor<br/>queue:work] --> DB
        C[cron<br/>schedule:run] --> DB
    end
    U([Browser]) -->|HTTPS| N
    M[Midtrans Sandbox] -->|webhook HTTPS| N
    P -->|Snap token| M
    W -->|SMTP| E[Mailtrap]
```

Setiap alat development punya pengganti di server:

| Di laptop (development) | Di VPS (production) |
|---|---|
| `php artisan serve` | **Nginx + PHP-FPM** |
| `npm run dev` | `npm run build` → file statis di `frontend/dist`, dilayani Nginx |
| Terminal `php artisan queue:work` | **Supervisor**: worker hidup terus dan menyala lagi jika mati |
| Terminal `php artisan schedule:work` | **cron**: `schedule:run` setiap menit |
| ngrok | Domain sendiri + **HTTPS gratis** (Certbot / Let's Encrypt) |
| `.env` dengan `APP_DEBUG=true` | `.env` dengan `APP_ENV=production`, `APP_DEBUG=false` |
| MySQL Laragon (`root` tanpa password) | User MySQL khusus aplikasi dengan password kuat |

Yang perlu disiapkan:

| Kebutuhan | Keterangan |
|---|---|
| VPS | Image **Ubuntu 26.04 LTS**, RAM **2 GB**, 1 vCPU, disk 20 GB+, akses `root` lewat SSH |
| Domain | Domain atau subdomain yang DNS-nya bisa diatur, mis. `tiket.domainanda.com` |
| Repositori GitHub | Paling mudah publik (lihat catatan repo privat di Langkah 1) |
| Key Midtrans Sandbox & Mailtrap | Sama dengan yang dipakai di laptop |

Isi folder `deploy/` di proyek ini:

| File | Dipasang ke | Fungsi |
|---|---|---|
| `deploy/nginx.conf` | `/etc/nginx/sites-available/tiket-event` | Web server: React + API dalam satu domain |
| `deploy/supervisor.conf` | `/etc/supervisor/conf.d/tiket-event-worker.conf` | Queue worker (email) |
| `deploy/cron` | `/etc/cron.d/tiket-event` | Scheduler (expire otomatis) |
| `deploy/deploy.sh` | Dijalankan langsung | Deploy ulang setelah ada perubahan kode |

> ✅ **Sudah digladi.** Perintah di Langkah 3–12 sudah dijalankan pada VPS tiruan (Ubuntu 26.04.1 + systemd di Docker:
> PHP 8.5.4, Node 24.22, MySQL 8.4.11, Nginx 1.28.3). Smoke test Playwright terhadap VPS itu lulus **15/15**.
> Yang juga dicoba: `deploy.sh`, cron meng-expire order, email lewat Supervisor, dan semua layanan hidup lagi setelah reboot.
> Yang **tidak** bisa digladi tanpa VPS dan domain sungguhan: DNS, firewall `ufw`, swap, HTTPS Certbot, dan webhook yang
> dikirim Midtrans langsung lewat internet ke VPS.

#### Langkah 1 — Simpan kode di GitHub (di laptop)

Buat repositori kosong di GitHub (tanpa README), lalu dari folder proyek:

```bash
git init
git add .
git status                       # pastikan TIDAK ada .env, vendor/, node_modules/, dan CLAUDE.md
git commit -m "Final project Tiket Event"
git branch -M main
git remote add origin https://github.com/USERNAME/tiket-event.git
git push -u origin main
```

💡 **Penjelasan:**
- `.env` backend dan frontend diabaikan oleh `.gitignore` di foldernya masing-masing. `.gitignore` di folder utama
  mengabaikan `CLAUDE.md`, karena file catatan itu berisi key Midtrans & Mailtrap.
- `.gitattributes` memaksa file di `deploy/` memakai line ending **LF**. Skrip `.sh` ber-line ending CRLF (Windows)
  gagal dijalankan di Linux dengan error `$'\r': command not found`.
- **Repo privat:** VPS butuh izin membaca repo. Di VPS jalankan `ssh-keygen -t ed25519`, tempel isi
  `~/.ssh/id_ed25519.pub` ke GitHub → repo → **Settings → Deploy keys**, lalu clone dengan URL
  `git@github.com:USERNAME/tiket-event.git`.

#### Langkah 2 — Sewa VPS & arahkan domain

1. Saat membuat VPS, pilih image **Ubuntu 26.04 LTS**. Catat **IP publik** dan password `root` (atau pasang SSH key).
2. Di pengelola DNS domain, buat **A record**: *Name* `tiket`, *Value* `IP_VPS`.
3. Cek dari laptop: `nslookup tiket.domainanda.com` harus menampilkan IP VPS. Perubahan DNS bisa butuh beberapa menit
   sampai beberapa jam, jadi kerjakan langkah ini lebih dulu.

> ⚠️ **Hanya tersedia Ubuntu 24.04?** PHP bawaannya 8.3, padahal `composer.lock` proyek ini butuh **PHP 8.4+**
> (paket Symfony 8). Tambahkan `sudo add-apt-repository ppa:ondrej/php` sebelum Langkah 4, lalu ganti
> `php-fpm php-cli php-mysql ...` menjadi `php8.4-fpm php8.4-cli php8.4-mysql php8.4-mbstring php8.4-xml php8.4-curl
> php8.4-zip php8.4-bcmath php8.4-intl`. Langkah lain sama. *(Varian ini belum digladi.)*

#### Langkah 3 — Login & amankan server

Windows 10/11 sudah punya `ssh` di PowerShell.

```bash
ssh root@IP_VPS

apt update && apt upgrade -y
adduser deploy                   # buat user biasa, isi password-nya
usermod -aG sudo deploy          # izinkan user deploy memakai sudo

# Firewall: hanya SSH, HTTP, dan HTTPS yang boleh masuk
ufw allow OpenSSH
ufw allow http
ufw allow https
ufw enable

exit
ssh deploy@IP_VPS                # mulai sekarang bekerja sebagai user deploy
```

Jika `root` login memakai SSH key, salin key itu ke user baru sebelum `exit`:
`rsync --archive --chown=deploy:deploy ~/.ssh /home/deploy`.

Opsional untuk RAM ≤ 2 GB, tambahkan swap agar `composer` dan `npm` tidak kehabisan memori:

```bash
sudo fallocate -l 2G /swapfile
sudo chmod 600 /swapfile
sudo mkswap /swapfile
sudo swapon /swapfile
echo '/swapfile none swap sw 0 0' | sudo tee -a /etc/fstab
```

💡 **Penjelasan:**
- Jangan bekerja sebagai `root` sehari-hari. Satu salah ketik bisa merusak sistem. User `deploy` memakai `sudo`
  hanya saat perlu.
- `ufw` menutup semua port lain. Contohnya MySQL (3306) tidak bisa diakses dari internet.

#### Langkah 4 — Pasang software

```bash
# Node.js 24 LTS dari NodeSource (sama dengan versi di laptop)
curl -fsSL https://deb.nodesource.com/setup_24.x | sudo bash -

sudo apt install -y \
  nginx mysql-server \
  php-fpm php-cli php-mysql php-mbstring php-xml php-curl php-zip php-bcmath php-intl \
  composer nodejs git unzip acl supervisor cron \
  certbot python3-certbot-nginx

php -v                           # PHP 8.5.x
node -v                          # v24.x
composer -V
```

| Paket | Fungsi |
|---|---|
| `nginx` | Web server: melayani file React dan meneruskan `/api` ke PHP |
| `mysql-server` | Database |
| `php-fpm` + ekstensi | Menjalankan Laravel (`php-mysql` untuk MySQL, `php-curl` untuk Midtrans, dll.) |
| `composer` | Memasang dependency PHP |
| `nodejs` | Build React (`npm` ikut terpasang) |
| `git`, `unzip` | Mengambil kode dari GitHub; `unzip` dipakai Composer |
| `acl` | Memberi izin tulis folder untuk dua user sekaligus (Langkah 7) |
| `supervisor` | Menjaga queue worker tetap hidup |
| `cron` | Menjalankan scheduler setiap menit |
| `certbot`, `python3-certbot-nginx` | Sertifikat HTTPS gratis dari Let's Encrypt |

💡 Node.js dipasang dari NodeSource karena paket `npm` bawaan Ubuntu masih versi 9 dan membawa ratusan paket tambahan.
Semua layanan (Nginx, MySQL, PHP-FPM, Supervisor, cron) langsung berjalan dan otomatis menyala saat VPS reboot.

#### Langkah 5 — Buat database

```bash
sudo mysql
```

```sql
CREATE DATABASE tiket_event;
CREATE USER 'tiket'@'localhost' IDENTIFIED BY 'GantiDenganPasswordKuat';
GRANT ALL PRIVILEGES ON tiket_event.* TO 'tiket'@'localhost';
EXIT;
```

💡 `root` MySQL di Ubuntu masuk lewat `sudo`, tanpa password. Aplikasi memakai user `tiket` yang hanya bisa
mengakses database `tiket_event`. Hindari karakter `#`, spasi, dan tanda kutip di password agar aman ditulis di `.env`.

#### Langkah 6 — Ambil kode dari GitHub

```bash
sudo mkdir -p /var/www/tiket-event
sudo chown deploy:deploy /var/www/tiket-event
git clone https://github.com/USERNAME/tiket-event.git /var/www/tiket-event
```

#### Langkah 7 — Siapkan backend

```bash
cd /var/www/tiket-event/backend
composer install --no-dev --optimize-autoloader

# Izin tulis storage & cache untuk user deploy DAN www-data (user PHP-FPM)
sudo setfacl -R -m u:www-data:rwX -m u:deploy:rwX storage bootstrap/cache
sudo setfacl -dR -m u:www-data:rwX -m u:deploy:rwX storage bootstrap/cache

cp .env.example .env
nano .env                        # simpan: Ctrl+O lalu Enter, keluar: Ctrl+X
```

Ubah baris-baris berikut di 📄 `backend/.env` (yang lain biarkan):

```env
APP_ENV=production
APP_DEBUG=false
APP_URL=https://tiket.domainanda.com
FRONTEND_URL=https://tiket.domainanda.com
LOG_LEVEL=error

DB_DATABASE=tiket_event
DB_USERNAME=tiket
DB_PASSWORD=GantiDenganPasswordKuat

# Mailtrap: sama dengan di laptop
MAIL_USERNAME=xxxxxxxxxxxxxx
MAIL_PASSWORD=xxxxxxxxxxxxxx

MIDTRANS_MERCHANT_ID=Gxxxxxxxxx
MIDTRANS_SERVER_KEY=SB-Mid-server-xxxxxxxxxxxxxxxx
MIDTRANS_CLIENT_KEY=SB-Mid-client-xxxxxxxxxxxxxxxx
MIDTRANS_IS_PRODUCTION=false
MIDTRANS_NOTIFICATION_URL=https://tiket.domainanda.com/api/midtrans/notification
```

Lanjutkan:

```bash
php artisan key:generate
php artisan migrate --force
php artisan db:seed --force                  # data demo: 5 event + akun admin & budi
php artisan user:password admin@tiket.test   # WAJIB: ganti password demo
php artisan user:password budi@tiket.test
php artisan storage:link
php artisan optimize                         # cache config, route, event, dan view
```

📄 `backend/app/Console/Commands/ChangeUserPassword.php`

```php
<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

use function Laravel\Prompts\password;

/**
 * Ganti password akun lewat terminal, mis. akun demo hasil seeder setelah deploy.
 * Password diketik tersembunyi, jadi tidak tersimpan di riwayat terminal.
 *
 * Contoh: php artisan user:password admin@tiket.test
 */
#[Signature('user:password {email : Email akun yang password-nya diganti}')]
#[Description('Ganti password sebuah akun')]
class ChangeUserPassword extends Command
{
    public function handle(): int
    {
        $user = User::where('email', $this->argument('email'))->first();

        if (! $user) {
            $this->error('Akun tidak ditemukan.');

            return self::FAILURE;
        }

        $password = password(
            label: "Password baru untuk {$user->email}",
            required: true,
            validate: fn (string $value) => strlen($value) < 8 ? 'Minimal 8 karakter.' : null,
        );

        $user->update(['password' => $password]); // otomatis di-hash oleh cast 'hashed'

        // Hapus token lama: siapa pun yang sudah login dengan password lama harus login ulang
        $user->tokens()->delete();

        $this->info('Password berhasil diganti.');

        return self::SUCCESS;
    }
}
```

💡 **Penjelasan:**
- `--no-dev`: paket khusus development (PHPUnit, Pint, Faker, dll.) tidak dipasang. `--optimize-autoloader` membuat
  peta class sekali di awal, sehingga aplikasi lebih cepat.
- **Kenapa `setfacl`?** Ada dua user yang menulis ke `storage/`: `deploy` (saat menjalankan artisan) dan `www-data`
  (PHP-FPM, worker, cron). Dengan `chmod` biasa, file log yang dibuat satu user sering tidak bisa ditulis user lain,
  hasilnya error 500 `Permission denied`. Opsi `-d` (*default*) membuat izin itu ikut berlaku untuk file baru.
- `APP_DEBUG=false` **wajib**. Jika `true`, halaman error menampilkan isi konfigurasi, termasuk Server Key Midtrans.
- `APP_URL` dipakai untuk membentuk URL banner (`/storage/banners/...`). `FRONTEND_URL` dipakai untuk link di email.
- `MIDTRANS_NOTIFICATION_URL` membuat Midtrans mengirim webhook transaksi dari server ini ke VPS
  (header `X-Override-Notification`, lihat `MidtransService`). Notification URL di dashboard tetap menunjuk ke ngrok
  laptop, sehingga laptop dan VPS bisa berjalan bersamaan dengan satu akun Sandbox.
- `--force`: di production Laravel menolak `migrate`/`db:seed` tanpa konfirmasi. Opsi ini menjawab "ya".
- `user:password` adalah perintah buatan proyek ini. Password diketik tersembunyi (tidak tersimpan di riwayat terminal),
  minimal 8 karakter, dan semua token login lama dihapus. Akun demo berpassword `password` di server publik berarti
  siapa pun bisa masuk sebagai admin.
- `php artisan optimize` membaca `.env` sekali lalu menyimpannya di cache. **Setiap kali `.env` diubah, jalankan ulang
  `php artisan optimize`.**

#### Langkah 8 — Build frontend

```bash
cd /var/www/tiket-event/frontend
cp .env.example .env
nano .env
```

📄 `frontend/.env`:

```env
VITE_API_URL=https://tiket.domainanda.com/api
VITE_MIDTRANS_CLIENT_KEY=SB-Mid-client-xxxxxxxxxxxxxxxx
VITE_MIDTRANS_SNAP_URL=https://app.sandbox.midtrans.com/snap/snap.js
```

```bash
npm ci
npm run build                    # hasil di frontend/dist
```

💡 **Penjelasan:**
- Nilai `VITE_*` **ditanam ke file JavaScript saat build**. Mengubah `frontend/.env` tidak berpengaruh sampai
  `npm run build` dijalankan lagi.
- Semua `VITE_*` bisa dibaca siapa pun lewat browser, jadi hanya Client Key yang boleh ada di sini.
- `npm ci` memasang versi persis dari `package-lock.json`, sehingga hasilnya sama dengan di laptop.

#### Langkah 9 — Konfigurasi Nginx

```bash
cd /var/www/tiket-event
sudo cp deploy/nginx.conf /etc/nginx/sites-available/tiket-event
sudo nano /etc/nginx/sites-available/tiket-event        # ganti tiket.domainanda.com dengan domain Anda
sudo ln -s /etc/nginx/sites-available/tiket-event /etc/nginx/sites-enabled/
sudo rm /etc/nginx/sites-enabled/default
sudo nginx -t                    # harus "syntax is ok" sebelum reload
sudo systemctl reload nginx
```

Buka `http://tiket.domainanda.com`: beranda sudah tampil (masih HTTP).

📄 `deploy/nginx.conf`

```nginx
# Nginx untuk Tiket Event: frontend React dan API Laravel dalam SATU domain.
#   https://tiket.domainanda.com/        -> React (frontend/dist)
#   https://tiket.domainanda.com/api/... -> Laravel (backend/public/index.php)
# Karena satu domain, browser tidak perlu izin CORS.
#
# Pasang di VPS (ganti dulu tiket.domainanda.com dengan domain Anda):
#   sudo cp deploy/nginx.conf /etc/nginx/sites-available/tiket-event
server {
    listen 80;
    listen [::]:80;
    server_name tiket.domainanda.com;

    # Halaman React hasil "npm run build"
    root /var/www/tiket-event/frontend/dist;
    index index.html;

    server_tokens off;          # sembunyikan versi Nginx
    client_max_body_size 5M;    # batas upload (banner maksimal 2 MB)

    gzip on;
    gzip_types text/css application/javascript application/json image/svg+xml;

    # API Laravel: semua request /api/... dijalankan oleh index.php milik Laravel
    location /api/ {
        root /var/www/tiket-event/backend/public;
        try_files $uri /index.php?$query_string;
    }

    # File upload (banner), tersedia setelah "php artisan storage:link"
    location /storage/ {
        root /var/www/tiket-event/backend/public;
        try_files $uri =404;
    }

    # Satu-satunya file PHP yang boleh dijalankan
    location = /index.php {
        root /var/www/tiket-event/backend/public;
        include fastcgi_params;
        fastcgi_param SCRIPT_FILENAME $document_root/index.php;
        fastcgi_pass unix:/run/php/php-fpm.sock;
    }

    # JS/CSS hasil build punya hash di namanya, jadi aman di-cache selama 1 tahun
    location /assets/ {
        try_files $uri =404;
        add_header Cache-Control "public, max-age=31536000, immutable";
    }

    # React Router: path yang bukan file (mis. /my-tickets) dijawab dengan index.html
    location / {
        try_files $uri $uri/ /index.html;
    }
}
```

💡 **Penjelasan:**
- `root` menunjuk ke `frontend/dist`. Folder `backend/` tidak bisa diakses langsung dari browser, jadi `.env` aman.
- `location /api/` meneruskan semua request API ke `backend/public/index.php` lewat PHP-FPM. Hanya file itu yang boleh
  dijalankan sebagai PHP.
- `location /` dengan `try_files ... /index.html`: path seperti `/my-tickets` bukan file sungguhan, jadi Nginx
  menjawabnya dengan `index.html`, lalu React Router yang menampilkan halamannya. Tanpa baris ini, refresh halaman = 404.
- `/run/php/php-fpm.sock` selalu menunjuk ke PHP-FPM versi yang terpasang, jadi config tidak perlu diubah saat PHP di-upgrade.
- `client_max_body_size`: batas bawaan Nginx 1 MB. Tanpa baris ini, upload banner 2 MB ditolak dengan error 413.
- Selalu jalankan `sudo nginx -t` sebelum reload. Config yang salah bisa mematikan Nginx.

#### Langkah 10 — HTTPS gratis (Let's Encrypt)

```bash
sudo certbot --nginx -d tiket.domainanda.com
```

Isi email dan setujui syaratnya. Certbot mengambil sertifikat, menambahkan blok HTTPS ke config Nginx, dan mengalihkan
HTTP ke HTTPS. Sertifikat berlaku 90 hari dan diperpanjang otomatis. Cek perpanjangannya dengan
`sudo certbot renew --dry-run`.

💡 HTTPS **wajib** untuk aplikasi ini:
1. Kamera scanner check-in hanya mau menyala di HTTPS (atau `localhost`).
2. Login dan token Sanctum terkirim terenkripsi.
3. Browser memblokir halaman HTTPS yang memanggil API lewat HTTP (*mixed content*), jadi semua bagian harus HTTPS.

Certbot butuh DNS yang sudah mengarah ke VPS (Langkah 2) dan port 80 yang terbuka (Langkah 3).

#### Langkah 11 — Queue worker & scheduler

```bash
cd /var/www/tiket-event
sudo cp deploy/supervisor.conf /etc/supervisor/conf.d/tiket-event-worker.conf
sudo supervisorctl reread
sudo supervisorctl update
sudo supervisorctl status        # tiket-event-worker   RUNNING

sudo cp deploy/cron /etc/cron.d/tiket-event
```

📄 `deploy/supervisor.conf`

```ini
; Queue worker Laravel: mengirim email dari antrean (tabel jobs).
; Supervisor menjalankannya terus-menerus dan menyalakannya lagi jika berhenti.
;
; Pasang di VPS:
;   sudo cp deploy/supervisor.conf /etc/supervisor/conf.d/tiket-event-worker.conf
[program:tiket-event-worker]
command=php /var/www/tiket-event/backend/artisan queue:work --sleep=3 --tries=3 --max-time=3600
user=www-data
autostart=true
autorestart=true
stopasgroup=true
killasgroup=true
stopwaitsecs=60
redirect_stderr=true
stdout_logfile=/var/www/tiket-event/backend/storage/logs/worker.log
```

📄 `deploy/cron`

```text
# Scheduler Laravel: setiap menit menjalankan jadwal di routes/console.php
# (orders:expire = batalkan order pending yang lewat batas waktu bayar).
#
# Pasang di VPS:
#   sudo cp deploy/cron /etc/cron.d/tiket-event
#
# menit jam tgl bln hari  user      perintah
*       *   *   *   *     www-data  cd /var/www/tiket-event/backend && php artisan schedule:run >> /dev/null 2>&1
```

💡 **Penjelasan:**
- **Supervisor** menggantikan terminal `queue:work`. Worker berjalan sebagai `www-data` dan dinyalakan lagi otomatis jika
  berhenti atau VPS reboot. `--max-time=3600` membuat worker berhenti setiap jam lalu dinyalakan ulang Supervisor,
  sehingga pemakaian memorinya tidak terus membengkak.
- **cron** menggantikan `schedule:work`. Setiap menit `schedule:run` dijalankan, lalu Laravel menjalankan
  `orders:expire` sesuai jadwal di `routes/console.php`.
- Cek cron berjalan: `journalctl -u cron -n 5` harus memuat baris
  `(www-data) CMD ( cd /var/www/tiket-event/backend && php artisan schedule:run ...)`.

#### Langkah 12 — Uji aplikasi online

1. Buka `https://tiket.domainanda.com`: ada ikon gembok, daftar event tampil.
2. Masuk sebagai `admin@tiket.test` dengan password baru. Password lama `password` harus ditolak.
3. Tambah event dengan banner, lalu pastikan banner tampil di beranda.
4. Daftar akun customer, beli tiket, lalu bayar di Midtrans Payment Simulator. Status harus berubah sendiri menjadi
   **Pembayaran Berhasil** (webhook masuk ke VPS), dan email masuk ke Mailtrap.
5. Di HP, buka **Scan Check-in** (login admin), lalu scan QR tiket yang tampil di layar laptop.
6. Refresh di halaman `/my-tickets`: tidak boleh 404.

Lalu jalankan smoke test dari laptop terhadap server (PowerShell, folder `frontend`):

```powershell
$env:E2E_BASE_URL = "https://tiket.domainanda.com"
$env:E2E_REMOTE = "1"
$env:E2E_ADMIN_PASSWORD = "password-admin-yang-baru"
npm run test:e2e
```

💡 `E2E_REMOTE=1` dibutuhkan karena laptop tidak bisa menjalankan `php artisan` di VPS, jadi langkah "expire
dipercepat" dilewati. Order pending dari tes itu akan dibatalkan cron sekitar 35 menit kemudian, sekaligus membuktikan
scheduler di VPS berjalan. Smoke test meninggalkan data uji (akun `e2e-…@tiket.test` dan 2 order) di database VPS.

Tempat melihat log saat ada masalah:

| Yang dicek | Perintah |
|---|---|
| Error Laravel | `tail -f /var/www/tiket-event/backend/storage/logs/laravel.log` |
| Worker & email | `tail -f /var/www/tiket-event/backend/storage/logs/worker.log` |
| Error Nginx | `sudo tail -f /var/log/nginx/error.log` |
| Request masuk (mis. webhook) | `sudo tail -f /var/log/nginx/access.log` |
| Status layanan | `systemctl status nginx php8.5-fpm mysql` dan `sudo supervisorctl status` |
| Email gagal | `php artisan queue:failed`, kirim ulang dengan `php artisan queue:retry all` |

> Email dari VPS tetap masuk ke inbox **Mailtrap Sandbox**, bukan ke penerima asli. Untuk email sungguhan, pakai layanan
> pengirim (Mailtrap Email Sending, Brevo, Resend, dll.) dengan domain terverifikasi. Cukup ganti nilai `MAIL_*` di `.env`.

### 10.6 Deploy ulang setelah ada perubahan

Alurnya selalu sama: ubah kode di laptop → commit & push ke GitHub → jalankan skrip ini di VPS.

```bash
bash /var/www/tiket-event/deploy/deploy.sh
```

📄 `deploy/deploy.sh`

```bash
#!/usr/bin/env bash
# Deploy ulang setelah ada perubahan kode yang sudah di-push ke GitHub.
# Jalankan di VPS sebagai user deploy:
#   bash /var/www/tiket-event/deploy/deploy.sh
set -euo pipefail                 # berhenti di perintah pertama yang gagal

cd "$(dirname "$0")/.."           # pindah ke folder proyek (induk folder deploy/)

echo "==> 1/4 Ambil kode terbaru dari GitHub"
git pull --ff-only

echo "==> 2/4 Backend: dependency, migration, cache"
cd backend
composer install --no-dev --optimize-autoloader --no-interaction
php artisan migrate --force
php artisan optimize              # cache config, route, event, dan view

echo "==> 3/4 Frontend: build ulang"
cd ../frontend
npm ci
npm run build

echo "==> 4/4 Restart queue worker agar memakai kode baru"
cd ../backend
php artisan queue:restart

echo "Selesai! Aplikasi sudah memakai kode terbaru."
```

💡 **Penjelasan:**
- `set -euo pipefail` membuat skrip berhenti pada perintah pertama yang gagal, sehingga build tidak berlanjut dengan
  kode setengah jadi.
- `git pull --ff-only` menolak jika ada file yang diubah langsung di VPS. Aturannya: **jangan edit kode di server**.
  Selalu lewat laptop → GitHub → `deploy.sh`.
- `queue:restart` diperlukan karena worker menyimpan kode lama di memori. Supervisor langsung menyalakan worker baru.
- PHP-FPM membaca file PHP yang berubah secara otomatis (OPcache memeriksa perubahan), jadi tidak perlu restart.
- Mengubah `.env` tidak perlu `deploy.sh`. Cukup edit, lalu jalankan `php artisan optimize` (backend) atau
  `npm run build` (frontend). Tambahkan `php artisan queue:restart` agar worker ikut membaca nilai baru.

**Pindah ke Midtrans Production** (hanya setelah akun diverifikasi): ganti key ke Production, set
`MIDTRANS_IS_PRODUCTION=true` dan `VITE_MIDTRANS_SNAP_URL=https://app.midtrans.com/snap/snap.js`, lalu jalankan
`php artisan optimize` dan `npm run build`.

### 10.7 Masalah yang sering muncul saat deploy

| Gejala | Penyebab & solusi |
|---|---|
| `composer install`: `symfony/... requires php >=8.4.1` | PHP di VPS masih 8.3 (Ubuntu 24.04) → pakai Ubuntu 26.04 atau PPA `ondrej/php` (Langkah 2) |
| `composer` atau `npm` berhenti dengan pesan `Killed` | RAM habis → tambah swap (Langkah 3) |
| `502 Bad Gateway` | PHP-FPM mati → `sudo systemctl restart php8.5-fpm`, cek `fastcgi_pass` di config Nginx |
| Error 500, log berisi `Permission denied` di `storage/` | Izin folder → ulangi kedua perintah `setfacl` di Langkah 7 |
| Error 500 tanpa detail | Normal karena `APP_DEBUG=false` → baca `storage/logs/laravel.log` |
| Refresh `/my-tickets` menghasilkan 404 | Baris `try_files $uri $uri/ /index.html` hilang dari config Nginx |
| Upload banner: `413 Request Entity Too Large` | `client_max_body_size` belum diatur di config Nginx |
| Banner 404 atau URL-nya `localhost` | `APP_URL` salah atau lupa `storage:link` → perbaiki, lalu `php artisan optimize` |
| Mengubah `.env` backend tidak berpengaruh | Config tersimpan di cache → `php artisan optimize` |
| Frontend masih memanggil `localhost:8000` | `frontend/.env` di VPS belum diisi sebelum build → isi, lalu `npm run build` |
| Certbot gagal (`Timeout during connect` / `NXDOMAIN`) | DNS belum mengarah ke VPS atau port 80 tertutup → cek `nslookup` dan `sudo ufw status` |
| Kamera scanner tidak mau menyala | Belum HTTPS → Langkah 10 |
| Sudah bayar tapi status tetap pending | Webhook tidak sampai → cek `MIDTRANS_NOTIFICATION_URL` dan `access.log` Nginx |
| Email tidak terkirim | Worker mati → `sudo supervisorctl status`, lalu baca `worker.log` dan `php artisan queue:failed` |
| Order pending tidak pernah kedaluwarsa | cron tidak berjalan → cek `/etc/cron.d/tiket-event` dan `journalctl -u cron` |
| `deploy.sh`: `$'\r': command not found` | Skrip ter-commit dengan line ending CRLF → pastikan `.gitattributes` ikut di-commit |
| `git pull` gagal (`Not possible to fast-forward`) | Ada file yang diedit langsung di VPS → `git status`, kembalikan dengan `git checkout -- <file>` |

### 🧑‍🏫 Catatan Mengajar P10

- Minta siswa saling menguji aplikasi teman (*peer testing*) memakai checklist 10.1 dan mencatat bug di GitHub Issues.
- Jalankan `npm run test:e2e` di depan kelas sebagai penutup: semua skenario berjalan sendiri dalam ±5 menit.
- Ingatkan agar `.env` tidak ikut ter-push: cek dengan `git status` sebelum commit.
- **Persiapan demo deploy:** sewa VPS dan buat A record **sehari sebelumnya** (DNS butuh waktu). Langkah 3–4 (update +
  pasang software, ±10 menit) boleh dikerjakan sebelum kelas, agar waktu kelas fokus ke Langkah 5–12 (±60 menit termasuk penjelasan).
- Mulai demo dengan tabel "laptop vs VPS". Siswa lebih mudah mengikuti jika tahu setiap langkah menggantikan apa.
- Momen yang paling berkesan untuk ditunjukkan: refresh `/my-tickets` sebelum dan sesudah `try_files`; gembok HTTPS
  setelah Certbot; scan QR memakai kamera HP; lalu smoke test Playwright yang berjalan terhadap domain asli.
- Setelah demo, data uji bisa dibersihkan dengan `php artisan migrate:fresh --seed --force`, lalu ganti lagi password
  akun demo dengan `user:password`.

---

## P11 — Presentasi

### Alur demo (±10 menit per siswa)

1. **Pengantar (1 menit):** masalah yang diselesaikan dan teknologi yang dipakai.
2. **ERD & arsitektur (2 menit):** 7 tabel + diagram alur pembayaran.
3. **Demo customer (3 menit):** cari event → pilih tiket → bayar di simulator → status otomatis lunas → email → Tiket Saya + QR.
4. **Demo admin (2 menit):** tambah event + jenis tiket → dashboard → scan QR tiket tadi → scan ulang ditolak.
5. **Bagian tersulit (1 menit):** jelaskan `lockForUpdate`, signature webhook, atau idempotensi.
6. **Tanya jawab (1 menit).**

### Pertanyaan yang bisa diajukan penguji

- Apa yang terjadi jika dua orang membeli tiket terakhir bersamaan?
- Kenapa status pembayaran tidak diambil dari `onSuccess` Snap?
- Bagaimana kamu tahu notifikasi benar-benar dari Midtrans?
- Apa yang terjadi jika Midtrans mengirim notifikasi yang sama tiga kali?
- Kenapa email dikirim lewat queue dan setelah commit?
- Bagaimana kuota kembali jika customer tidak jadi membayar?

### Rubrik penilaian (usulan)

| Aspek | Bobot | Kriteria |
|---|---|---|
| Fitur | 35% | Semua halaman customer & admin berjalan end-to-end |
| Keamanan & keandalan pembayaran | 25% | Lock kuota, signature, idempoten, expire, key di `.env` |
| Kualitas kode | 15% | Form Request, Resource, Service, penamaan rapi, commit teratur |
| UI/UX | 15% | Rapi, responsif, ada loading/empty/error state |
| Presentasi | 10% | Demo lancar, mampu menjelaskan alur dan menjawab pertanyaan |

---

## Lampiran

### A. Daftar endpoint API

| Method | Endpoint | Akses | Keterangan |
|---|---|---|---|
| GET | `/api/events?search=` | Publik | Daftar event published + jenis tiket |
| GET | `/api/events/{slug}` | Publik | Detail event |
| POST | `/api/register` | Publik | Daftar customer, balas token |
| POST | `/api/login` | Publik | Masuk, balas token |
| POST | `/api/logout` | Login | Hapus token aktif |
| GET | `/api/me` | Login | Data user login |
| POST | `/api/checkout` | Login | Buat order + Snap token |
| GET | `/api/orders` | Login | Riwayat order milik sendiri |
| GET | `/api/orders/{order_code}` | Login | Detail order (+ tiket) |
| GET | `/api/my-tickets` | Login | Tiket dari order lunas |
| GET/POST | `/api/admin/events` | Admin | Daftar / tambah event (multipart) |
| GET/PUT/DELETE | `/api/admin/events/{id}` | Admin | Detail / ubah (`POST` + `_method=PUT` jika ada file) / hapus |
| GET/POST | `/api/admin/ticket-types?event_id=` | Admin | Daftar / tambah jenis tiket |
| GET/PUT/DELETE | `/api/admin/ticket-types/{id}` | Admin | Detail / ubah / hapus |
| GET | `/api/admin/orders?status=&search=&page=` | Admin | Semua transaksi (paginasi) |
| POST | `/api/admin/checkin` | Admin | Check-in `{ code }` |
| GET | `/api/admin/stats` | Admin | Ringkasan dashboard |
| POST | `/api/midtrans/notification` | Midtrans (signature) | Webhook pembayaran |

Contoh response checkout:

```json
{
  "data": {
    "id": 1,
    "order_code": "INV-20261014-RTCOFS",
    "total": 720000,
    "status": "pending",
    "snap_token": "826f6533-aa1e-4305-84b7-98929ca9ff8e",
    "expires_at": "2026-10-14T12:22:12.000000Z",
    "paid_at": null,
    "items": [
      { "id": 1, "qty": 3, "price": 200000, "subtotal": 600000, "ticket_type": { "name": "Front Row" } }
    ]
  }
}
```

### B. Jebakan pembayaran & di mana ditangani

| Jebakan | Ditangani di |
|---|---|
| `gross_amount` harus sama dengan total `item_details` | `MidtransService::createSnapToken()`: total dihitung dari `order_items` yang sama |
| `order_id` tidak boleh dipakai ulang | `OrderService::generateOrderCode()`, setiap checkout = order baru |
| `gross_amount` webhook berupa string | `MidtransService::isValidSignature()` memakai nilai apa adanya |
| Webhook datang lebih dari sekali | `OrderService::handleNotification()`: lock + cek status |
| Kuota tertahan order yang tidak dibayar | Webhook `expire` + scheduler `orders:expire` |
| Overselling | `lockForUpdate()` di `OrderService::checkout()` |
| Email terkirim walau transaksi gagal | `afterCommit()` di Mailable |

### C. Perintah yang sering dipakai

```bash
# Backend
php artisan serve                      # server API
php artisan queue:work                 # pengirim email (antrean)
php artisan schedule:work              # scheduler (expire otomatis)
php artisan migrate:fresh --seed       # reset database + data contoh
php artisan route:list --path=api      # daftar route
php artisan tinker                     # konsol interaktif
php artisan orders:expire              # jalankan expire manual
php artisan midtrans:simulate {kode} settlement   # simulasi webhook
php artisan user:password {email}      # ganti password akun (mis. akun demo di server)
php artisan optimize                   # cache config/route/view (production)
php artisan config:clear               # baca ulang .env
vendor/bin/pint                        # rapikan format kode PHP

# Frontend
npm run dev        # server development
npm run lint       # cek kode (oxlint)
npm run build      # build produksi

# VPS (P10)
bash /var/www/tiket-event/deploy/deploy.sh   # deploy ulang
sudo supervisorctl status                    # status queue worker
```

### D. Ide pengembangan (tugas bonus)

- Halaman profil & ganti password
- Kategori event dan filter tanggal di Home
- Kirim QR sebagai lampiran PDF di email (`barryvdh/laravel-dompdf`)
- Refund/batal order oleh admin (Midtrans Cancel API)
- Rate limiting login (`throttle:5,1`)
- Feature test PHPUnit untuk checkout & webhook
- Lazy load halaman admin dengan `React.lazy()`

### E. Screenshot

| Customer | Admin |
|---|---|
| ![Checkout](docs/screenshots/checkout.png) | ![Dashboard](docs/screenshots/admin-dashboard.png) |
| ![Tiket Saya](docs/screenshots/my-tickets.png) | ![Scanner](docs/screenshots/admin-scanner.png) |

Tampilan mobile:

<img src="docs/screenshots/mobile-tickets.png" alt="Tiket Saya di HP" width="300" />
