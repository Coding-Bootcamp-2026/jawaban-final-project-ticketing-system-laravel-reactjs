# P10 (lanjutan) — Panduan Deploy ke VPS Sumopod

Panduan ini membawa aplikasi Tiket Event dari laptop sampai **online di internet** memakai VPS dan domain dari
[Sumopod](https://sumopod.com), penyedia lokal yang dibayar dengan rupiah. Ditulis untuk **pemula**: setiap langkah
menjelaskan perintah apa yang diketik, **di mana** mengetiknya, dan apa yang **seharusnya muncul**.

| | |
|---|---|
| **Hasil akhir** | `https://domainanda.my.id` (React) dan `https://domainanda.my.id/api` (Laravel) di satu server |
| **Waktu** | ±1,5–2 jam untuk pertama kali |
| **Biaya** (November 2026) | VPS 2 vCPU / 2 GB / 40 GB: Rp 60.000/bulan. Domain `.my.id`: Rp 4.500 untuk tahun pertama |
| **Server** | Ubuntu 26.04 LTS: PHP 8.5, Node.js 24, MySQL 8.4, Nginx 1.28 |

> ✅ **Sudah dipraktikkan.** Seluruh langkah dijalankan pada VPS Sumopod sungguhan (provider Tencent, region Singapore)
> pada 22 November 2026, sampai pembayaran Midtrans Sandbox berhasil dan email terkirim. Contoh "hasil yang
> diharapkan" diambil dari deploy tersebut. Halaman pendaftaran akun dan pembayaran top up tidak ikut dicatat; ikuti saja
> petunjuk di layar.

> Memakai DigitalOcean atau penyedia lain? Ikuti [Panduan Deploy ke VPS DigitalOcean](P10b-deploy-vps.md). Panduan itu
> juga berisi penjelasan lebih panjang untuk setiap istilah dan tabel masalah umum yang lebih lengkap.

## Daftar isi

- [Bagian 0 — Sebelum mulai](#bagian-0--sebelum-mulai)
- [Bagian A — Siapkan kode di GitHub](#bagian-a--siapkan-kode-di-github)
- [Bagian B — Akun dan saldo Sumopod](#bagian-b--akun-dan-saldo-sumopod)
- [Bagian C — Beli VPS](#bagian-c--beli-vps)
- [Bagian D — Beli domain dan arahkan ke VPS](#bagian-d--beli-domain-dan-arahkan-ke-vps)
- [Bagian E — Masuk ke server dan amankan](#bagian-e--masuk-ke-server-dan-amankan)
- [Bagian F — Pasang software](#bagian-f--pasang-software)
- [Bagian G — Buat database](#bagian-g--buat-database)
- [Bagian H — Ambil kode dari GitHub](#bagian-h--ambil-kode-dari-github)
- [Bagian I — Siapkan backend Laravel](#bagian-i--siapkan-backend-laravel)
- [Bagian J — Build frontend React](#bagian-j--build-frontend-react)
- [Bagian K — Konfigurasi Nginx](#bagian-k--konfigurasi-nginx)
- [Bagian L — Pasang HTTPS gratis](#bagian-l--pasang-https-gratis)
- [Bagian M — Queue worker dan scheduler](#bagian-m--queue-worker-dan-scheduler)
- [Bagian N — Uji aplikasi online](#bagian-n--uji-aplikasi-online)
- [Bagian O — Perawatan setelah online](#bagian-o--perawatan-setelah-online)
- [Bagian P — Masalah umum di Sumopod](#bagian-p--masalah-umum-di-sumopod)
- [🧑‍🏫 Catatan Mengajar (Sumopod)](#-catatan-mengajar-sumopod)

---

## Bagian 0 — Sebelum mulai

### 0.1 Gambaran besar

Di laptop, aplikasi dijalankan dengan beberapa terminal (`php artisan serve`, `npm run dev`, `queue:work`, ngrok). Di
server, setiap terminal itu digantikan program yang berjalan sendiri di latar belakang:

| Di laptop (development) | Di VPS (production) |
|---|---|
| `php artisan serve` | **Nginx + PHP-FPM** |
| `npm run dev` | `npm run build` → file statis di `frontend/dist`, dilayani Nginx |
| Terminal `php artisan queue:work` | **Supervisor**: worker hidup terus dan menyala lagi jika mati |
| Terminal `php artisan schedule:work` | **cron**: `schedule:run` setiap menit |
| ngrok | Domain sendiri + **HTTPS gratis** (Certbot / Let's Encrypt) |

### 0.2 Istilah yang perlu diketahui

| Istilah | Artinya |
|---|---|
| **VPS** | Komputer Linux sewaan di data center yang menyala 24 jam |
| **IP publik** | Alamat angka server di internet, mis. `203.0.113.10` |
| **Domain & DNS** | Nama yang mudah diingat (`domainanda.my.id`). DNS adalah "buku telepon" yang menerjemahkan nama itu ke IP |
| **A record** | Satu baris di DNS yang berbunyi "nama ini → IP ini" |
| **SSH** | Cara masuk ke terminal server dari laptop, lewat perintah `ssh` |
| **sudo** | Awalan perintah agar user biasa menjalankan perintah sebagai root (admin Linux) |
| **apt** | "Play Store"-nya Ubuntu: untuk memasang program |
| **Nginx** | Web server: menerima request dari browser, lalu memberikan file React atau meneruskannya ke PHP |
| **PHP-FPM** | Program yang menjalankan kode PHP (Laravel) untuk Nginx |
| **Supervisor** | Penjaga proses: menjalankan `queue:work` terus-menerus dan menyalakannya lagi jika mati |
| **cron** | Penjadwal Linux: menjalankan perintah pada waktu tertentu (di sini setiap menit) |
| **HTTPS** | Koneksi terenkripsi (ikon gembok). Sertifikatnya gratis dari Let's Encrypt lewat program **Certbot** |
| **ufw** | Firewall sederhana di Ubuntu: mengatur port mana yang boleh diakses dari internet |
| **nano** | Editor teks di terminal, dipakai untuk mengubah file seperti `.env` |
| **Deploy key** | Kunci SSH yang memberi izin server membaca satu repo GitHub (untuk repo privat) |

### 0.3 Bedanya dengan panduan DigitalOcean

| Hal | DigitalOcean (P10b) | Sumopod (panduan ini) |
|---|---|---|
| Pembayaran | Kartu kredit/PayPal, dolar, ditagih per detik | **Kredit** rupiah (top up dulu), ditagih per bulan |
| Sistem operasi | Dipilih saat membuat Droplet | **Bawaannya Ubuntu 24.04, harus diganti ke 26.04** |
| User untuk login | `root`, lalu membuat user `deploy` | Langsung **`ubuntu`** (sudah bisa `sudo`) |
| `sudo` meminta password? | Ya | **Tidak** |
| Swap | Ditambah sendiri | **Sudah ada 2 GB** |
| Domain dan DNS | Dibeli dan diatur di tempat lain | Dibeli dan diatur di **dashboard Sumopod** juga |

### 0.4 Yang perlu disiapkan

- [ ] Laptop Windows 10/11 dengan **PowerShell** atau **Windows Terminal** (`ssh` sudah terpasang bawaan)
- [ ] Akun **Sumopod** dan saldo minimal **Rp 64.500** (VPS Rp 60.000 + domain Rp 4.500)
- [ ] Kode proyek sudah ada di **GitHub** (publik atau privat)
- [ ] **Midtrans Sandbox**: Merchant ID, Client Key, Server Key (Dashboard Midtrans → Settings → Access Keys)
- [ ] **Mailtrap**: username & password SMTP (Mailtrap → Email Testing → Inbox → SMTP Settings)

### 0.5 Lembar catatan

Salin tabel ini ke Notepad dan isi sambil mengikuti panduan. **Jangan** simpan lembar ini di repo GitHub, dan jangan
kirim password ke chat atau grup.

| Nama | Contoh | Nilai Anda |
|---|---|---|
| IP publik VPS | `203.0.113.10` | |
| Password VPS (user `ubuntu`) | (dibuat di Bagian C) | |
| Domain aplikasi | `domainanda.my.id` | |
| Password database `tiket` | (dibuat di Bagian G) | |
| Password baru akun `admin@tiket.test` | (dibuat di Bagian I) | |
| Alamat repo GitHub | `github.com/NAMA-AKUN/NAMA-REPO` | |
| Midtrans: Merchant ID / Client Key / Server Key | `G…` / `SB-Mid-client-…` / `SB-Mid-server-…` | |
| Mailtrap: username / password | | |

### 0.6 Cara membaca panduan ini

**Di mana perintah diketik.** Setiap blok perintah diberi tanda:

- 💻 **Laptop** — PowerShell di laptop Anda. Cara membukanya: tekan tombol **Windows**, ketik `PowerShell`, lalu Enter.
  Prompt-nya seperti `PS C:\Users\nama>`
- 🖥️ **VPS** — terminal server setelah login SSH (Bagian E). Prompt-nya seperti `ubuntu@VM-15-127-ubuntu:~$`

Prompt (`PS C:\...>`, `ubuntu@...$`) **tidak ikut diketik**. Ketik hanya perintahnya.

> 💡 Biarkan **dua jendela** PowerShell terbuka: satu untuk login ke VPS, satu lagi untuk perintah di laptop (mis.
> `nslookup`). Lihat prompt-nya sebelum mengetik, agar tidak salah tempat.

**Yang harus diganti.** Tulisan berikut adalah contoh dan harus diganti dengan nilai dari lembar catatan:

| Tulisan di panduan | Ganti dengan |
|---|---|
| `IP_VPS` | IP publik VPS Anda |
| `domainanda.my.id` | Domain aplikasi Anda |
| `NAMA-AKUN/NAMA-REPO` | Pemilik dan nama repo GitHub, mis. `Coding-Bootcamp-2026/tiket-event` |
| `PASSWORD_DB` | Password database dari Bagian G |

**Tips terminal:**

- **Menempel (paste)** di PowerShell/Windows Terminal: klik kanan atau `Ctrl+V`.
- Saat mengetik **password SSH**, layar **tidak menampilkan apa pun** (bukan error). Ketik saja lalu tekan Enter.
- `Ctrl+C` menghentikan perintah yang sedang berjalan. Panah atas `↑` memanggil perintah sebelumnya.
- Setiap langkah ada **hasil yang diharapkan**. Jika hasilnya berbeda, cocokkan dulu dengan
  [Bagian P](#bagian-p--masalah-umum-di-sumopod) sebelum lanjut.
- Blok perintah yang berisi beberapa baris boleh ditempel sekaligus.

**Cara memakai nano** (editor teks di terminal, dipakai di Bagian I, J, K, M, dan O):

| Tombol | Fungsi |
|---|---|
| Panah `↑ ↓ ← →` | Memindahkan kursor (mouse tidak bisa dipakai untuk memindahkan kursor) |
| `Ctrl+W` | Mencari teks, mis. ketik `APP_ENV` lalu Enter |
| `Backspace` / `Delete` | Menghapus karakter |
| Klik kanan / `Ctrl+V` | Menempel teks dari laptop |
| `Ctrl+O`, lalu `Enter` | **Menyimpan** file |
| `Ctrl+X` | Keluar. Jika ditanya *Save modified buffer?*, tekan `Y` lalu `Enter` |

Jika file yang dibuka belum ada, nano menampilkan layar kosong dan file baru dibuat saat disimpan. Cara ini dipakai
untuk membuat file konfigurasi server di Bagian K, M, dan O.

---

## Bagian A — Siapkan kode di GitHub

**Tujuan:** server akan mengambil kode dari GitHub, jadi kode terbaru harus sudah di-push.

💻 **Laptop**, dari folder proyek:

```powershell
git status
```

Hasil yang diharapkan: tidak ada file yang belum di-commit. Jika masih ada, commit dan push dulu:

```powershell
git add .
git commit -m "Siap deploy"
git push
```

Pastikan `.env`, `vendor/`, `node_modules/`, dan `CLAUDE.md` **tidak** ikut ter-commit. Penjelasan lengkap dan cara
membuat repo baru ada di [panduan DigitalOcean, Bagian A](P10b-deploy-vps.md#bagian-a--siapkan-kode-di-github).

✅ **Selesai jika:** `git status` bersih dan kode terbaru sudah ada di GitHub.

---

## Bagian B — Akun dan saldo Sumopod

### B1. Daftar dan masuk

Buka <https://sumopod.com>, daftar akun, lalu klik tombol **Dashboard** di kanan atas. Menu ada di samping kiri:
**VPS** dan **Domains** (bagian *Infrastructure*), serta **Billing** (bagian *Account*).

### B2. Isi saldo (top up)

Sumopod memakai **kredit**: saldo diisi dulu, lalu VPS dan domain dibayar dari saldo itu (1 kredit = Rp 1).

1. Menu **Billing** → tombol **Topup**.
2. Isi saldo minimal **64.500** kredit dan selesaikan pembayarannya.
3. Saldo tampil di **Current Credits**. Riwayat pemakaian ada di tab **Transactions**.

> ⚠️ Kredit Sumopod **tidak bisa dicairkan atau dikembalikan** (refund). Isi secukupnya.

✅ **Selesai jika:** **Current Credits** di menu **Billing** minimal 64.500.

---

## Bagian C — Beli VPS

### C1. Membuat VPS

Menu **VPS** → tombol **Create**, lalu isi formulirnya dari atas ke bawah:

| Bagian | Isi |
|---|---|
| **VPS Name** | `Deploy Tiket Event` (minimal 3 karakter) |
| **Root Password** | Password VPS: 12–30 karakter, minimal 3 dari: huruf kecil, huruf besar, angka, simbol. Simbol yang boleh: ``( ) ` ~ ! @ # $ % ^ & * - + = _`` atau klik **Generate**. **Catat di lembar catatan**, karena Sumopod tidak menyimpannya |
| **Select Provider** | **Tencent** |
| **Select Region** | **Jakarta** atau **Singapore** (keduanya dekat dari Indonesia) |
| **Select Operating System** | Ketik `26.04` di kolom pencarian, lalu pilih **Ubuntu Server 26.04 LTS 64bit** |
| **Select Server Plan** | Tencent **2 vCPU, 2 GB, 40 GB** — Rp 60.000/bulan |

Periksa **Configuration Summary** di sebelah kanan, lalu klik **Create VPS**.

> ⚠️ **Jangan lupa ganti sistem operasinya.** Pilihan bawaannya **Ubuntu Server 24.04**, yang hanya punya PHP 8.3,
> padahal aplikasi ini butuh PHP 8.4 ke atas. Dengan Ubuntu 24.04, `composer install` di Bagian I akan gagal. Sudah
> terlanjur? Lihat [C3](#c3-terlanjur-memilih-ubuntu-2404-ganti-os).

### C2. Catat IP dan user VPS

Menu **VPS** → pada baris VPS Anda, klik **Manage**. Di tab **Access** (bagian *VPS Access Information*):

| Kolom | Contoh | Keterangan |
|---|---|---|
| **Public IP Address** | `203.0.113.10` | Catat sebagai `IP_VPS` |
| **Username** | `ubuntu` | Dipakai untuk login SSH, **bukan** `root` |
| **Password** | (tidak ditampilkan) | Password yang Anda buat di C1 |

Tombol penting di bagian atas halaman ini:

| Tombol / tab | Fungsi |
|---|---|
| **Web Console** | Membuka terminal server langsung di browser, jika SSH dari laptop bermasalah |
| **Reset Password** | Membuat password baru jika lupa |
| **Restart** | Menyalakan ulang VPS |
| **Firewall** | Aturan bawaannya *Allow All* (semua port terbuka). Biarkan saja; firewall diatur di server (Bagian E) |
| **Configuration** | Melihat sistem operasi, mengganti OS (**Change OS**), atau reset VPS |

### C3. Terlanjur memilih Ubuntu 24.04? Ganti OS

Cek dulu: tab **Configuration** → bagian *System Information* → **Operating System**. Jika tertulis `ubuntu_24_04`:

1. Masih di tab **Configuration**, klik **Change OS** (bagian *Change Operating System*).
2. **Select New Operating System**: ketik `26.04`, pilih **Ubuntu Server 26.04 LTS 64bit**.
3. **New root password**: buat password baru (aturannya sama seperti C1) dan catat.
4. Ketik `change os` di kolom konfirmasi, tunggu kotak *Security Verification* menampilkan **Success!**, lalu klik
   **Change OS**.
5. Tunggu beberapa menit. Setelah selesai, **Operating System** berubah menjadi `ubuntu_26_04`.

> ⚠️ Change OS **menghapus seluruh isi VPS**. Aman dilakukan selama VPS masih baru dan kosong.

✅ **Selesai jika:** VPS berstatus **active**, **Operating System** di tab **Configuration** tertulis `ubuntu_26_04`, dan IP publik sudah dicatat.

---

## Bagian D — Beli domain dan arahkan ke VPS

**Tujuan:** saat orang membuka `domainanda.my.id`, DNS mengarahkannya ke IP VPS. Kerjakan sedini mungkin karena
pendaftaran domain bisa memakan waktu.

### D1. Beli domain

1. Menu **Domains** → tombol **+ Domain**.
2. Ketik nama domain yang diinginkan di kolom **Domain Name**, mis. `domainanda.my.id`, lalu klik **Search**.
3. Pilih domain yang masih tersedia dan selesaikan pendaftarannya. Domain `.my.id` adalah pilihan termurah untuk
   perorangan.
4. Pendaftaran biasanya selesai dalam 24 jam (sering hanya beberapa menit), dan ada email konfirmasi. Domain yang sudah
   aktif muncul di menu **Domains** dengan status **active**.

### D2. Cek nameserver

Menu **Domains** → klik **Manage** pada domain Anda → tab **Nameserver**. Isinya harus:

```text
ns1.sumopod.com
ns2.sumopod.com
```

Biarkan seperti itu. Artinya DNS domain diatur dari dashboard Sumopod (tab **DNS Management**).

> Domain dibeli di tempat lain (Niagahoster, Rumahweb, Cloudflare, dll.)? Buat A record di panel tempat DNS domain itu
> diatur, ikuti [panduan DigitalOcean, Bagian C](P10b-deploy-vps.md#bagian-c--arahkan-domain-ke-droplet).

### D3. Buat A record

Masih di halaman domain → tab **DNS Management** → tombol **Add Record**. Isi jendela *Add DNS Record*:

| Kolom | Isi |
|---|---|
| **Record Type** | `A - IPv4 Address` |
| **Name** | `@` (artinya domain utama, `domainanda.my.id`) |
| **Value** | IP VPS, mis. `203.0.113.10`. Bisa juga klik **Select VPS** lalu pilih VPS Anda |
| **TTL (Time to Live)** | `5 minutes` |

Klik **Add Record**. Muncul pesan *DNS record added successfully*, dan tabel berisi satu baris:

```text
DOMAIN/SUBDOMAIN     TYPE   VALUE/DATA     TTL
domainanda.my.id     A      203.0.113.10   300
```

💡 **Ingin memakai subdomain?** Isi **Name** dengan `tiket`, sehingga alamat aplikasi menjadi `tiket.domainanda.my.id`.
Pakai alamat itu di seluruh panduan.

### D4. Cek apakah DNS sudah aktif

💻 **Laptop:**

```powershell
nslookup domainanda.my.id 8.8.8.8
```

Hasil yang diharapkan (baris `Address` terakhir berisi IP VPS):

```text
Server:  dns.google
Address:  8.8.8.8

Non-authoritative answer:
Name:    domainanda.my.id
Address:  203.0.113.10
```

Pada deploy percobaan, DNS sudah aktif beberapa menit setelah record dibuat. Jika belum:

| Hasil | Artinya |
|---|---|
| `*** dns.google can't find domainanda.my.id: Server failed` | Belum ada record di DNS Management, atau baru saja dibuat. DNS Sumopod belum menjawab apa pun sebelum ada record pertama. Tunggu 5–10 menit lalu ulangi |
| Hanya baris `Name:` tanpa baris `Address` | Domain sudah aktif, tetapi tidak ada A record (mis. record pernah dihapus) → buat A record (D3) |
| `Non-existent domain` | Domain belum selesai didaftarkan, atau salah ketik |
| IP lain | Value record salah ketik |

Bagian E–K tetap bisa dikerjakan sambil menunggu. DNS **wajib** sudah aktif sebelum Bagian L (HTTPS).

✅ **Selesai jika:** `nslookup domainanda.my.id 8.8.8.8` menampilkan IP VPS.

---

## Bagian E — Masuk ke server dan amankan

### E1. Login pertama

💻 **Laptop:**

```powershell
ssh ubuntu@IP_VPS
```

Saat pertama kali, SSH menanyakan apakah server ini bisa dipercaya. Ketik `yes` lalu Enter, kemudian ketik password VPS
(tidak terlihat saat diketik):

```text
The authenticity of host '203.0.113.10 (203.0.113.10)' can't be established.
ED25519 key fingerprint is: SHA256:...
This key is not known by any other names.
Are you sure you want to continue connecting (yes/no/[fingerprint])? yes
Warning: Permanently added '203.0.113.10' (ED25519) to the list of known hosts.
ubuntu@203.0.113.10's password:
Welcome to Ubuntu 26.04.1 LTS (GNU/Linux 7.0.0-30-generic x86_64)
...
ubuntu@VM-15-127-ubuntu:~$
```

Hasil yang diharapkan: prompt berubah menjadi `ubuntu@VM-…-ubuntu:~$`. Mulai sekarang perintah diketik **di server**.
Angka di nama `VM-…` berbeda di setiap VPS.

> `Permission denied, please try again.` → password salah, atau Anda mengetik `root@` (pakai `ubuntu@`). Lupa password?
> Pakai **Reset Password** di halaman VPS.

### E2. Cek hak `sudo`

🖥️ **VPS:**

```bash
sudo whoami
```

Hasil yang diharapkan: `root`, **tanpa** diminta password. User `ubuntu` di Sumopod sudah boleh menjalankan perintah
sebagai root, jadi panduan ini **tidak** membuat user `deploy` seperti di panduan DigitalOcean.

### E3. Perbarui sistem

🖥️ **VPS:**

```bash
sudo apt update && sudo apt upgrade -y
```

Tunggu sampai prompt muncul lagi (1–5 menit). Jika muncul layar ungu/biru *Which services should be restarted?*, cukup
tekan **Enter**. Jika di akhir ada tulisan bahwa restart diperlukan (`*** System restart required ***`), atau Anda ragu,
jalankan:

```bash
ls /var/run/reboot-required && sudo reboot
```

Jika muncul `/var/run/reboot-required`, server akan restart dan koneksi SSH terputus. Tunggu ±1 menit, lalu login lagi
dengan `ssh ubuntu@IP_VPS`. Jika muncul `No such file or directory`, restart tidak diperlukan.

### E4. Nyalakan firewall

🖥️ **VPS:**

```bash
sudo ufw allow OpenSSH
sudo ufw allow http
sudo ufw allow https
sudo ufw enable
```

Saat `ufw enable` bertanya *Command may disrupt existing ssh connections. Proceed with operation (y|n)?*, jawab `y`.
Cek hasilnya:

```bash
sudo ufw status
```

```text
Status: active

To                         Action      From
--                         ------      ----
OpenSSH                    ALLOW       Anywhere
80/tcp                     ALLOW       Anywhere
443                        ALLOW       Anywhere
OpenSSH (v6)               ALLOW       Anywhere (v6)
80/tcp (v6)                ALLOW       Anywhere (v6)
443 (v6)                   ALLOW       Anywhere (v6)
```

> ⚠️ Baris `OpenSSH ALLOW` **wajib** ada sebelum `ufw enable`. Jika lupa dan SSH terputus, buka **Web Console** di
> halaman VPS, login sebagai `ubuntu`, lalu jalankan `sudo ufw allow OpenSSH`.

### E5. Cek swap (tidak perlu ditambah)

🖥️ **VPS:**

```bash
swapon --show
```

```text
NAME      TYPE SIZE USED PRIO
/swap.img file   2G 2.7M   -1
```

VPS Sumopod **sudah punya swap 2 GB** (memori cadangan di disk), cukup untuk `composer install` dan `npm run build`.
**Jangan** menambah swap lagi.

✅ **Selesai jika:** Anda bisa login dengan `ssh ubuntu@IP_VPS`, `sudo whoami` menjawab `root`, dan `sudo ufw status` menampilkan `Status: active`.

---

## Bagian F — Pasang software

### F1. Tambahkan sumber Node.js 24

🖥️ **VPS:**

```bash
curl -fsSL https://deb.nodesource.com/setup_24.x | sudo bash -
```

Tunggu sampai prompt muncul lagi. Baris terakhir boleh berupa iklan *N|solid Runtime*; abaikan saja.

### F2. Pasang semua program

🖥️ **VPS:**

```bash
sudo apt install -y \
  nginx mysql-server \
  php-fpm php-cli php-mysql php-mbstring php-xml php-curl php-zip php-bcmath php-intl \
  composer nodejs git unzip acl supervisor cron \
  certbot python3-certbot-nginx
```

Proses ini 2–5 menit. Tunggu sampai prompt muncul lagi. Jika muncul layar ungu/biru, cukup tekan **Enter**.

| Program | Fungsi |
|---|---|
| `nginx` | Web server: melayani file React dan meneruskan `/api` ke PHP |
| `mysql-server` | Database |
| `php-fpm` + ekstensi | Menjalankan Laravel (`php-mysql` untuk MySQL, `php-curl` untuk Midtrans, dll.) |
| `composer` | Memasang dependency PHP |
| `nodejs` | Build React (`npm` ikut terpasang) |
| `git`, `unzip` | Mengambil kode dari GitHub; `unzip` dipakai Composer |
| `acl` | Memberi izin tulis folder untuk dua user sekaligus (Bagian I) |
| `supervisor` | Menjaga queue worker tetap hidup |
| `cron` | Menjalankan scheduler setiap menit |
| `certbot`, `python3-certbot-nginx` | Sertifikat HTTPS gratis dari Let's Encrypt |

### F3. Cek hasil pemasangan

🖥️ **VPS:**

```bash
php -v
node -v
composer -V
mysql --version
nginx -v
systemctl is-active nginx mysql php8.5-fpm supervisor cron
```

Hasil yang diharapkan (nomor versi kecil boleh sedikit berbeda):

```text
PHP 8.5.4 (cli) (built: ...) (NTS)
...
v24.22.3
Composer version 2.9.5 2026-01-29 11:40:53
PHP version 8.5.4 (/usr/bin/php8.5)
Run the "diagnose" command to get more detailed diagnostics output.
mysql  Ver 8.4.13-0ubuntu0.26.04.2 for Linux on x86_64 ((Ubuntu))
nginx version: nginx/1.28.3 (Ubuntu)
active
active
active
active
active
```

Yang penting: PHP **8.4 atau lebih baru**, dan perintah terakhir menampilkan `active` **lima kali**.

**Tes dari browser.** 💻 Buka `http://IP_VPS` di laptop. Halaman **Welcome to nginx!** harus tampil. Jika DNS sudah
aktif, `http://domainanda.my.id` juga menampilkan halaman yang sama. Browser mungkin memperingatkan koneksi **tidak
aman** karena masih `http://`; itu normal, HTTPS dipasang di Bagian L.

✅ **Selesai jika:** Perintah terakhir di F3 menampilkan `active` lima kali, dan `http://IP_VPS` menampilkan *Welcome to nginx!*.

---

## Bagian G — Buat database

### G1. Buat password database

🖥️ **VPS:**

```bash
openssl rand -hex 16
```

Hasilnya 32 huruf/angka acak, misalnya:

```text
8de057e691a6b2a655df446846843c6a
```

**Salin ke lembar catatan** sebagai `PASSWORD_DB`. Cara menyalin dari terminal: blok teksnya dengan mouse, lalu klik
kanan (di Windows Terminal juga bisa `Ctrl+C`).

### G2. Buat database dan user

🖥️ **VPS:**

```bash
sudo mysql
```

Prompt berubah menjadi `mysql>`. Siapkan dulu perintahnya di Notepad: salin empat baris di bawah, lalu ganti
`PASSWORD_DB` dengan password dari G1. Tanda kutip `'` dan titik koma `;` **ikut diketik**.

```sql
CREATE DATABASE tiket_event;
CREATE USER 'tiket'@'localhost' IDENTIFIED BY 'PASSWORD_DB';
GRANT ALL PRIVILEGES ON tiket_event.* TO 'tiket'@'localhost';
EXIT;
```

Tempel ke terminal **satu baris setiap kali**, tekan Enter, dan pastikan jawabannya `Query OK` sebelum menempel baris
berikutnya. Hasil yang diharapkan:

```text
mysql> CREATE DATABASE tiket_event;
Query OK, 1 row affected (0.05 sec)

mysql> CREATE USER 'tiket'@'localhost' IDENTIFIED BY '8de057e691a6b2a655df446846843c6a';
Query OK, 0 rows affected (0.05 sec)

mysql> GRANT ALL PRIVILEGES ON tiket_event.* TO 'tiket'@'localhost';
Query OK, 0 rows affected (0.04 sec)

mysql> EXIT;
Bye
```

> Muncul `ERROR 1064 ... syntax`? Biasanya karena tanda kutip atau titik koma hilang. Ketik ulang baris itu dengan
> teliti. `ERROR 1396 ... CREATE USER failed`? User `tiket` sudah pernah dibuat; lanjut saja ke baris `GRANT`.

### G3. Coba login dengan user baru

🖥️ **VPS:**

```bash
mysql -u tiket -p -e "SHOW DATABASES;"
```

Masukkan `PASSWORD_DB` saat diminta. Hasil yang diharapkan:

```text
+--------------------+
| Database           |
+--------------------+
| information_schema |
| performance_schema |
| tiket_event        |
+--------------------+
```

✅ **Selesai jika:** `SHOW DATABASES` dengan user `tiket` menampilkan `tiket_event`.

---

## Bagian H — Ambil kode dari GitHub

### H1. Siapkan folder aplikasi

🖥️ **VPS:**

```bash
sudo mkdir -p /var/www/tiket-event
sudo chown ubuntu:ubuntu /var/www/tiket-event
ls -ld /var/www/tiket-event
```

Hasil yang diharapkan: folder milik user `ubuntu`.

```text
drwxr-xr-x 2 ubuntu ubuntu 4096 Nov 22 00:49 /var/www/tiket-event
```

Repo publik atau privat? Buka repo di GitHub: jika di samping nama repo ada label **Private**, ikuti H2b. Jika
**Public**, ikuti H2a.

### H2a. Jika repo **publik**

```bash
git clone https://github.com/NAMA-AKUN/NAMA-REPO.git /var/www/tiket-event
```

Lanjut ke [H3](#h3-cek-hasil-clone).

### H2b. Jika repo **privat** (memakai deploy key)

**1. Buat kunci SSH di server** — 🖥️ **VPS:**

```bash
ssh-keygen -t ed25519 -C "vps-tiket-event" -N "" -f ~/.ssh/id_ed25519
cat ~/.ssh/id_ed25519.pub
```

Baris terakhir adalah **kunci publik**, satu baris panjang yang diawali `ssh-ed25519`. Salin **seluruh** baris itu,
dari `ssh-ed25519` sampai `vps-tiket-event`:

```text
ssh-ed25519 AAAAC3NzaC1lZDI1NTE5AAAA...panjang... vps-tiket-event
```

**2. Daftarkan di GitHub** — di browser, buka repo → **Settings** → **Deploy keys** → **Add deploy key**:

- **Title**: `VPS Sumopod`
- **Key**: tempel kunci publik tadi
- **Allow write access**: **jangan** dicentang (server cukup membaca)
- Klik **Add key**

> **Repo milik organisasi** dan muncul pesan *Deploy keys are disabled for this repository*? Organisasi GitHub yang baru
> dibuat **mematikan deploy key secara bawaan**. Owner organisasi harus mengaktifkannya: foto profil →
> **Organizations** → **Settings** di samping nama organisasi → bagian *Access* → **Member privileges** → **Deploy
> keys** → **Enabled** → **Save**. Setelah itu ulangi langkah 2.

**3. Uji koneksi** — 🖥️ **VPS:**

```bash
ssh -T git@github.com
```

Pertama kali, SSH menanyakan apakah `github.com` bisa dipercaya. Pastikan fingerprint-nya **persis** seperti di bawah
(ini fingerprint resmi GitHub), lalu ketik `yes`:

```text
The authenticity of host 'github.com (...)' can't be established.
ED25519 key fingerprint is: SHA256:+DiY3wvvV6TuJJhbpZisF/zLDA0zPMSvHdkr4UvCOqU
This key is not known by any other names.
Are you sure you want to continue connecting (yes/no/[fingerprint])? yes
Warning: Permanently added 'github.com' (ED25519) to the list of known hosts.
Hi NAMA-AKUN/NAMA-REPO! You've successfully authenticated, but GitHub does not provide shell access.
```

Baris terakhir (`Hi ... successfully authenticated`) menandakan berhasil.

> `git@github.com: Permission denied (publickey).` → deploy key belum ditambahkan, salah repo, atau kuncinya terpotong
> saat disalin. Ulangi langkah 2.

**4. Clone dengan alamat SSH:**

```bash
git clone git@github.com:NAMA-AKUN/NAMA-REPO.git /var/www/tiket-event
```

### H3. Cek hasil clone

```bash
ls /var/www/tiket-event
```

Hasil yang diharapkan:

```text
README.md  backend  deploy  docs  frontend
```

Boleh ada file lain di sampingnya; yang penting keempat folder itu ada.

✅ **Selesai jika:** `ls /var/www/tiket-event` menampilkan folder `backend`, `deploy`, `docs`, dan `frontend`.

---

## Bagian I — Siapkan backend Laravel

### I1. Pasang dependency PHP

🖥️ **VPS:**

```bash
cd /var/www/tiket-event/backend
composer install --no-dev --optimize-autoloader
```

Proses ini 1–3 menit. Hasil yang diharapkan di bagian akhir (nama paket boleh berbeda):

```text
  laravel/sanctum ................................................ DONE
  laravel/tinker ................................................. DONE
  nesbot/carbon .................................................. DONE
  nunomaduro/termwind ............................................ DONE
```

Muncul `requires php >=8.4.1`? OS masih Ubuntu 24.04, lihat [C3](#c3-terlanjur-memilih-ubuntu-2404-ganti-os).

### I2. Beri izin tulis folder `storage`

🖥️ **VPS**, masih di folder `backend`:

```bash
sudo setfacl -R -m u:www-data:rwX -m u:ubuntu:rwX storage bootstrap/cache
sudo setfacl -dR -m u:www-data:rwX -m u:ubuntu:rwX storage bootstrap/cache
```

Tidak ada output berarti berhasil.

💡 Ada dua user yang menulis ke `storage/`: `ubuntu` (saat Anda menjalankan `php artisan`) dan `www-data` (PHP-FPM,
queue worker, cron). Tanpa langkah ini muncul error 500 `Permission denied`.

### I3. Isi file `.env`

🖥️ **VPS:**

```bash
cp .env.example .env
nano .env
```

Isi file `.env` tampil di nano. Untuk **setiap** baris pada daftar di bawah:

1. Tekan `Ctrl+W`, ketik nama kuncinya (mis. `APP_ENV`), lalu Enter. Kursor melompat ke baris itu.
2. Tekan `End` untuk pindah ke ujung baris, lalu tekan `Backspace` sampai yang tersisa hanya `APP_ENV=`.
3. Ketik atau tempel nilai yang baru, sehingga barisnya persis seperti di daftar.

Baris lain **biarkan apa adanya**. Daftar baris yang diubah (ganti contoh nilainya dengan isi lembar catatan):

```env
APP_ENV=production
APP_DEBUG=false
APP_URL=https://domainanda.my.id
FRONTEND_URL=https://domainanda.my.id
LOG_LEVEL=error

DB_DATABASE=tiket_event
DB_USERNAME=tiket
DB_PASSWORD=PASSWORD_DB

MAIL_USERNAME=username-mailtrap
MAIL_PASSWORD=password-mailtrap

MIDTRANS_MERCHANT_ID=Gxxxxxxxxx
MIDTRANS_SERVER_KEY=SB-Mid-server-xxxxxxxxxxxxxxxx
MIDTRANS_CLIENT_KEY=SB-Mid-client-xxxxxxxxxxxxxxxx
MIDTRANS_IS_PRODUCTION=false
MIDTRANS_NOTIFICATION_URL=https://domainanda.my.id/api/midtrans/notification
```

Baris `MIDTRANS_IS_PRODUCTION` dan `MIDTRANS_NOTIFICATION_URL` ada di bagian paling bawah file.

Simpan dengan `Ctrl+O` → `Enter`, keluar dengan `Ctrl+X`. Lalu cek isinya:

```bash
grep -E "^(APP_ENV|APP_DEBUG|APP_URL|FRONTEND_URL|DB_|MAIL_USERNAME|MIDTRANS_)" .env
```

Hasil yang diharapkan (tentu dengan nilai Anda sendiri):

```text
APP_ENV=production
APP_DEBUG=false
APP_URL=https://domainanda.my.id
FRONTEND_URL=https://domainanda.my.id
DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=tiket_event
DB_USERNAME=tiket
DB_PASSWORD=8de057e691a6b2a655df446846843c6a
MAIL_USERNAME=1a2b3c4d5e6f70
MIDTRANS_MERCHANT_ID=G123456789
MIDTRANS_SERVER_KEY=SB-Mid-server-...
MIDTRANS_CLIENT_KEY=SB-Mid-client-...
MIDTRANS_IS_PRODUCTION=false
MIDTRANS_NOTIFICATION_URL=https://domainanda.my.id/api/midtrans/notification
```

Periksa satu per satu:

- Semua nilai terisi, tanpa spasi sebelum atau sesudah tanda `=`, dan tidak ada sisa tulisan contoh seperti `xxxx`.
- `DB_CONNECTION`, `DB_HOST`, dan `DB_PORT` tidak perlu diubah; nilai bawaannya sudah benar.
- `APP_DEBUG=false` **wajib**. Jika `true`, halaman error menampilkan isi konfigurasi, termasuk Server Key Midtrans.

Ada yang salah? Buka lagi dengan `nano .env`, perbaiki, simpan, lalu jalankan `grep` di atas sekali lagi.

### I4. Kunci aplikasi, tabel database, dan data demo

🖥️ **VPS:**

```bash
php artisan key:generate
php artisan migrate --force
php artisan db:seed --force
```

Hasil yang diharapkan:

```text
   INFO  Application key set successfully.

   INFO  Preparing database.
  Creating migration table ..................................... DONE

   INFO  Running migrations.
  0001_01_01_000000_create_users_table ......................... DONE
  ...
  2026_10_14_184045_create_payments_table ...................... DONE

   INFO  Seeding database.
```

### I5. Ganti password akun demo (wajib)

Seeder membuat akun `admin@tiket.test` dan `budi@tiket.test` dengan password `password`. Begitu situs online, siapa pun
bisa menebaknya, jadi **ganti sekarang**:

🖥️ **VPS:**

```bash
php artisan user:password admin@tiket.test
php artisan user:password budi@tiket.test
```

Setiap perintah meminta password baru (minimal 8 karakter). Yang tampil saat mengetik hanya titik-titik:

```text
 ┌ Password baru untuk admin@tiket.test ────────────────────────┐
 │ ••••••••••••••••                                             │
 └──────────────────────────────────────────────────────────────┘

Password berhasil diganti.
```

Catat password admin di lembar catatan. Password ini dipakai untuk login admin di Bagian N.

### I6. Link storage dan cache konfigurasi

🖥️ **VPS:**

```bash
php artisan storage:link
php artisan optimize
```

Hasil yang diharapkan:

```text
   INFO  The [public/storage] link has been connected to [storage/app/public].

   INFO  Caching framework bootstrap, configuration, and metadata.
  config ......................................................... 8.85ms DONE
  events ......................................................... 0.97ms DONE
  routes ........................................................ 12.09ms DONE
  views ......................................................... 20.64ms DONE
```

💡 Setiap kali `.env` diubah, jalankan ulang `php artisan optimize`, kalau tidak nilai baru tidak terbaca.

✅ **Selesai jika:** `php artisan optimize` selesai dengan empat baris `DONE`, dan password kedua akun demo sudah diganti.

---

## Bagian J — Build frontend React

🖥️ **VPS:**

```bash
cd /var/www/tiket-event/frontend
cp .env.example .env
nano .env
```

File ini pendek. Ubah dua baris pertama yang berisi nilai, dengan cara yang sama seperti di I3 (Client Key boleh ada di
frontend, Server Key **tidak boleh**). Hasil akhirnya harus seperti ini:

```env
# Alamat API Laravel
VITE_API_URL=https://domainanda.my.id/api

# Client Key Midtrans (aman berada di frontend)
VITE_MIDTRANS_CLIENT_KEY=SB-Mid-client-xxxxxxxxxxxxxxxx
VITE_MIDTRANS_SNAP_URL=https://app.sandbox.midtrans.com/snap/snap.js
```

Perhatikan `VITE_API_URL` diawali `https://` dan diakhiri `/api`. Simpan (`Ctrl+O`, `Enter`, `Ctrl+X`), lalu build:

```bash
sudo apt install npm
npm ci
npm run build
```

Proses ini ±1 menit. Hasil yang diharapkan di bagian akhir (nama file dan angka boleh berbeda):

```text
added 83 packages, and audited 84 packages in 20s
...
vite v8.3.4 building client environment for production...
dist/index.html                   0.73 kB │ gzip:   0.40 kB
dist/assets/index-B9YGSLEZ.css   46.76 kB │ gzip:   8.38 kB
dist/assets/index-96T3Cnqc.js   784.82 kB │ gzip: 239.71 kB
✓ built in 823ms
```

Peringatan *Some chunks are larger than 500 kB*, `npm notice`, atau `vulnerability` **bukan error**; build tetap
berhasil selama ada baris `✓ built in`.

💡 Nilai `VITE_*` **ditanam ke file JavaScript saat build**. Jika `frontend/.env` diubah, jalankan `npm run build` lagi.

✅ **Selesai jika:** `npm run build` diakhiri baris `✓ built in`.

---

## Bagian K — Konfigurasi Nginx

Nginx perlu tahu domain Anda dan letak file aplikasi. Untuk itu kita **membuat sendiri** satu file konfigurasi di VPS
dengan nano. File ini tidak ada di proyek Anda; isinya tinggal disalin dari panduan ini.

**K1. Buat file konfigurasi** — 🖥️ **VPS:**

```bash
sudo nano /etc/nginx/sites-available/tiket-event
```

Wajib memakai `sudo`, karena folder `/etc` milik sistem. File ini belum ada, jadi nano terbuka dengan **layar kosong**.
Salin **seluruh** isi kotak di bawah, dari baris `# Nginx untuk Tiket Event` sampai tanda `}` paling akhir. Lalu
tempel ke nano dengan klik kanan atau `Ctrl+V`.

**Isi file `/etc/nginx/sites-available/tiket-event`:**

```nginx
# Nginx untuk Tiket Event: frontend React dan API Laravel dalam SATU domain.
#   https://domainanda.my.id/        -> React (frontend/dist)
#   https://domainanda.my.id/api/... -> Laravel (backend/public/index.php)
# Karena satu domain, browser tidak perlu izin CORS.
server {
    listen 80;
    listen [::]:80;
    server_name domainanda.my.id;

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

**K2. Tulis domain Anda di file itu.** Masih di nano:

1. Tekan `Ctrl+W`, ketik `server_name`, lalu Enter. Kursor pindah ke baris `server_name domainanda.my.id;`.
2. Tekan `End` untuk ke ujung baris. Hapus `domainanda.my.id;` dengan `Backspace`.
3. Ketik domain Anda **beserta titik koma** di akhirnya, mis. `tiketku.my.id;`.
4. Simpan dengan `Ctrl+O`, lalu `Enter`. Keluar dengan `Ctrl+X`.

Hanya baris `server_name` yang perlu diganti. Tulisan `domainanda.my.id` di baris komentar (`#`) boleh dibiarkan.

Cek hasilnya:

```bash
grep server_name /etc/nginx/sites-available/tiket-event
```

Hasil yang diharapkan berisi domain Anda sendiri, mis.:

```text
    server_name tiketku.my.id;
```

Jika masih tertulis `domainanda.my.id`, domain belum diganti atau file belum disimpan. Buka lagi dengan
`sudo nano /etc/nginx/sites-available/tiket-event` lalu ulangi K2.

💡 Saat menyimpan muncul `[ Error writing ... Permission denied ]`? Anda lupa `sudo`. Keluar tanpa menyimpan
(`Ctrl+X`, tekan `N`), lalu ulangi K1 dengan `sudo nano`.

**K3. Aktifkan, uji, lalu muat ulang:**

```bash
sudo ln -s /etc/nginx/sites-available/tiket-event /etc/nginx/sites-enabled/tiket-event
sudo rm /etc/nginx/sites-enabled/default
sudo nginx -t
sudo systemctl reload nginx
```

Hasil `nginx -t` yang diharapkan:

```text
nginx: the configuration file /etc/nginx/nginx.conf syntax is ok
nginx: configuration file /etc/nginx/nginx.conf test is successful
```

Jika `nginx -t` menampilkan error (mis. `unexpected end of file` atau `unknown directive`), biasanya isi file
terpotong atau ada yang terhapus saat menempel. Buka lagi dengan `sudo nano /etc/nginx/sites-available/tiket-event`,
cocokkan dengan kotak di K1, simpan, lalu jalankan lagi `sudo nginx -t` sampai hasilnya `successful`. Setelah itu
baru `sudo systemctl reload nginx`.

Buka `http://domainanda.my.id`: beranda Tiket Event harus tampil dengan daftar event. Penjelasan isi file konfigurasi
ada di [panduan DigitalOcean, Bagian J](P10b-deploy-vps.md#bagian-j--konfigurasi-nginx).

✅ **Selesai jika:** `http://domainanda.my.id` menampilkan beranda Tiket Event dengan daftar event.

---

## Bagian L — Pasang HTTPS gratis

Syarat: DNS sudah aktif ([D4](#d4-cek-apakah-dns-sudah-aktif)) dan port 80 terbuka ([E4](#e4-nyalakan-firewall)).

🖥️ **VPS:**

```bash
sudo certbot --nginx -d domainanda.my.id
```

Certbot bertanya tiga hal. Tampilannya kurang lebih seperti ini (yang diketik: email, `Y`, `N`):

```text
Enter email address or hit Enter to skip.
 (Enter 'c' to cancel): emailanda@gmail.com
- - - - - - - - - - - - - - - - - - - - - - - - - - - - - - - - - - - - - - - -
Please read the Terms of Service at:
https://letsencrypt.org/documents/LE-SA-v1.8-July-06-2026.pdf
You must agree in order to register with the ACME server. Do you agree?
- - - - - - - - - - - - - - - - - - - - - - - - - - - - - - - - - - - - - - - -
(Y)es/(N)o: Y
Would you be willing, once your first certificate is successfully issued, to share your email address with the
Electronic Frontier Foundation ...?
(Y)es/(N)o: N
```

| Pertanyaan | Jawaban |
|---|---|
| *Enter email address* | Email Anda, atau tekan Enter untuk melewati |
| *Terms of Service ... Do you agree?* | `Y` (wajib) |
| *share your email address with the EFF* | `N` (bebas) |

Jika berhasil, akhirnya seperti ini:

```text
Deploying certificate
Successfully deployed certificate for domainanda.my.id to /etc/nginx/sites-enabled/tiket-event
Congratulations! You have successfully enabled HTTPS on https://domainanda.my.id
```

Buka `https://domainanda.my.id`: harus ada ikon **gembok**, dan `http://` otomatis dialihkan ke `https://`.

Sertifikat berlaku 90 hari dan **diperpanjang otomatis**. Cek perpanjangannya:

```bash
sudo certbot renew --dry-run
```

Hasil yang diharapkan: `Congratulations, all simulated renewals succeeded`.

✅ **Selesai jika:** `https://domainanda.my.id` menampilkan ikon gembok, dan `certbot renew --dry-run` berhasil.

---

## Bagian M — Queue worker dan scheduler

Sama seperti Nginx, kedua file konfigurasi di bagian ini dibuat sendiri di VPS dengan `sudo nano`. Isinya tidak perlu
diubah sama sekali.

### M1. Queue worker (pengirim email) dengan Supervisor

**Buat file konfigurasi worker** — 🖥️ **VPS:**

```bash
sudo nano /etc/supervisor/conf.d/tiket-event-worker.conf
```

Tempel seluruh isi kotak berikut, lalu simpan (`Ctrl+O`, `Enter`, `Ctrl+X`):

**Isi file `/etc/supervisor/conf.d/tiket-event-worker.conf`:**

```ini
; Queue worker Laravel: mengirim email dari antrean (tabel jobs).
; Supervisor menjalankannya terus-menerus dan menyalakannya lagi jika berhenti.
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

**Jalankan worker:**

```bash
sudo supervisorctl reread
sudo supervisorctl update
sudo supervisorctl status
```

Hasil yang diharapkan:

```text
tiket-event-worker: available
tiket-event-worker: added process group
tiket-event-worker               RUNNING   pid 18608, uptime 0:00:03
```

Jika `reread` menjawab `No config updates to processes`, file belum tersimpan atau namanya salah. Cek dengan
`ls /etc/supervisor/conf.d/`: harus ada `tiket-event-worker.conf`.

### M2. Scheduler (expire otomatis) dengan cron

**Buat file jadwal cron** — 🖥️ **VPS:**

```bash
sudo nano /etc/cron.d/tiket-event
```

Tempel seluruh isi kotak berikut, lalu simpan (`Ctrl+O`, `Enter`, `Ctrl+X`). Baris terakhir harus tetap **satu
baris** (dari `*` sampai `2>&1`), jangan sampai terpotong menjadi dua.

**Isi file `/etc/cron.d/tiket-event`:**

```text
# Scheduler Laravel: setiap menit menjalankan jadwal di routes/console.php
# (orders:expire = batalkan order pending yang lewat batas waktu bayar).
#
# menit jam tgl bln hari  user      perintah
*       *   *   *   *     www-data  cd /var/www/tiket-event/backend && php artisan schedule:run >> /dev/null 2>&1
```

Tunggu 1–2 menit, lalu cek:

```bash
sudo journalctl -u cron -n 5
```

Hasil yang diharapkan: ada baris berisi `(www-data) CMD ( cd /var/www/tiket-event/backend && php artisan schedule:run ...`.

Jika setelah 2 menit baris itu belum muncul, buka lagi file cron dengan `sudo nano /etc/cron.d/tiket-event` dan
cocokkan isinya dengan kotak di atas. Penjelasan kedua file konfigurasi ada di
[panduan DigitalOcean, Bagian L](P10b-deploy-vps.md#bagian-l--queue-worker-dan-scheduler).

✅ **Selesai jika:** `sudo supervisorctl status` menampilkan `RUNNING`, dan `journalctl` menampilkan baris `schedule:run`.

---

## Bagian N — Uji aplikasi online

### N1. Midtrans

Karena `MIDTRANS_NOTIFICATION_URL` sudah diisi di `.env` (I3), **dashboard Midtrans tidak perlu diubah**. Midtrans
mengirim webhook transaksi yang dibuat dari VPS ke `https://domainanda.my.id/api/midtrans/notification`.

### N2. Checklist di browser

1. Buka `https://domainanda.my.id`: ada ikon gembok, daftar event tampil.
2. Masuk sebagai `admin@tiket.test` dengan **password baru**. Password lama `password` harus ditolak.
3. Tambah event dengan banner, lalu pastikan banner tampil di beranda.
4. Daftar akun customer, beli tiket, lalu bayar di **Midtrans Payment Simulator**. Status harus berubah sendiri menjadi
   **Pembayaran Berhasil**, dan email masuk ke Mailtrap.
5. Di HP, buka **Scan Check-in** (login admin), lalu scan QR tiket yang tampil di layar laptop.
6. Refresh di halaman `/my-tickets`: tidak boleh 404.

### N3. Bukti webhook masuk

🖥️ **VPS:**

```bash
sudo grep "POST /api/midtrans/notification" /var/log/nginx/access.log | tail -5
```

Setelah membayar, harus ada dua baris berakhiran `200 ... "Veritrans"`: notifikasi `pending` lalu `settlement`.
Contoh dari deploy percobaan:

```text
149.129.227.68 - - [22/Nov/2026:01:18:35 +0800] "POST /api/midtrans/notification HTTP/1.1" 200 27 "-" "Veritrans"
147.139.206.250 - - [22/Nov/2026:01:18:53 +0800] "POST /api/midtrans/notification HTTP/1.1" 200 27 "-" "Veritrans"
```

Kode `403` berarti signature ditolak. Periksa `MIDTRANS_SERVER_KEY` di `.env`, lalu jalankan `php artisan optimize`.

### N4. Smoke test otomatis dari laptop (opsional)

💻 **Laptop**, folder `frontend`:

```powershell
$env:E2E_BASE_URL = "https://domainanda.my.id"
$env:E2E_REMOTE = "1"
$env:E2E_ADMIN_PASSWORD = "password-admin-yang-baru"
npm run test:e2e
```

Penjelasannya ada di [panduan DigitalOcean, M3](P10b-deploy-vps.md#m3-smoke-test-otomatis-dari-laptop).

✅ **Selesai jika:** Semua butir checklist N2 berhasil. 🎉 Aplikasi Anda sudah online!

---

## Bagian O — Perawatan setelah online

### O1. Deploy ulang setelah ada perubahan kode

Setiap kali kode berubah, langkah di server selalu sama: ambil kode terbaru, pasang dependency, migration, build
ulang, restart worker. Agar tidak mengetik satu per satu, langkah itu dikumpulkan dalam satu skrip `deploy.sh`.

**Buat skripnya (cukup sekali)** — 🖥️ **VPS:**

```bash
nano ~/deploy.sh
```

Kali ini **tanpa** `sudo`: skrip disimpan di folder rumah user `ubuntu` (`/home/ubuntu`), bukan di dalam folder
proyek. Tempel seluruh isi kotak berikut, lalu simpan (`Ctrl+O`, `Enter`, `Ctrl+X`):

**Isi file `~/deploy.sh`:**

```bash
#!/usr/bin/env bash
# Deploy ulang setelah ada perubahan kode yang sudah di-push ke GitHub.
# Jalankan di VPS (tanpa sudo):  bash ~/deploy.sh
set -euo pipefail                 # berhenti di perintah pertama yang gagal

cd /var/www/tiket-event           # pindah ke folder proyek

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

**Setiap ada perubahan kode:** push dari laptop ke GitHub, lalu 🖥️ **VPS:**

```bash
bash ~/deploy.sh
```

Jalankan **tanpa** `sudo`. Hasil yang diharapkan:

```text
==> 1/4 Ambil kode terbaru dari GitHub
...
==> 2/4 Backend: dependency, migration, cache
...
==> 3/4 Frontend: build ulang
✓ built in 712ms
==> 4/4 Restart queue worker agar memakai kode baru
Selesai! Aplikasi sudah memakai kode terbaru.
```

💡 `git pull --ff-only` menolak jika ada file proyek yang diedit langsung di VPS. Aturannya: **ubah kode di laptop**,
bukan di server. Penjelasan lengkap skrip ada di
[panduan DigitalOcean, N1](P10b-deploy-vps.md#n1-deploy-ulang-setelah-ada-perubahan-kode).

### O2. Mengubah `.env`

🖥️ **VPS:**

```bash
cd /var/www/tiket-event/backend
nano .env
php artisan optimize
php artisan queue:restart
```

Setelah `nano .env`, ubah nilainya lalu simpan (`Ctrl+O`, `Enter`, `Ctrl+X`) sebelum menjalankan dua perintah
berikutnya. Untuk `frontend/.env`: edit, lalu jalankan `npm run build` di folder `frontend`.

### O3. Restart layanan

🖥️ **VPS:**

```bash
sudo systemctl restart nginx
sudo systemctl restart php8.5-fpm
sudo supervisorctl restart tiket-event-worker
```

### O4. Backup database

🖥️ **VPS:**

```bash
mysqldump --no-tablespaces -u tiket -p tiket_event > ~/backup-$(date +%F).sql
ls -lh ~/backup-*.sql
```

Masukkan `PASSWORD_DB`. Hasilnya file seperti `backup-2026-11-22.sql` di folder rumah user `ubuntu`. Opsi
`--no-tablespaces` wajib; tanpa itu muncul error `Access denied; you need (at least one of) the PROCESS privilege(s)`.

Unduh ke laptop — 💻 **Laptop** (ganti tanggal di nama file):

```powershell
scp ubuntu@IP_VPS:~/backup-2026-11-22.sql .
```

File tersimpan di folder tempat PowerShell sedang berada. Memulihkan backup di server:
`mysql -u tiket -p tiket_event < ~/backup-2026-11-22.sql`.

### O5. Tempat melihat log

| Yang dicek | Perintah (🖥️ VPS) |
|---|---|
| Error Laravel | `tail -f /var/www/tiket-event/backend/storage/logs/laravel.log` |
| Worker & email | `tail -f /var/www/tiket-event/backend/storage/logs/worker.log` |
| Error Nginx | `sudo tail -f /var/log/nginx/error.log` |
| Request masuk (mis. webhook) | `sudo tail -f /var/log/nginx/access.log` |
| Status layanan | `systemctl status nginx php8.5-fpm mysql` dan `sudo supervisorctl status` |
| Email gagal | `php artisan queue:failed`, kirim ulang dengan `php artisan queue:retry all` |

`tail -f` terus menampilkan baris baru; tekan `Ctrl+C` untuk berhenti.

### O6. Masa aktif dan biaya

- VPS dan domain dibayar dari kredit. Masa aktif dan tanggal habisnya terlihat di kolom **EXPIRY** pada menu **VPS** dan
  **Domains**.
- Sakelar **AUTO RENEWAL** di menu yang sama mengatur perpanjangan otomatis. Matikan jika VPS atau domain tidak akan
  dipakai lagi setelah masa aktifnya habis.
- Sebelum masa aktif VPS habis, backup database dulu ([O4](#o4-backup-database)).

### O7. Zona waktu server (opsional)

Jam di log server memakai zona waktu bawaan VPS, yaitu `Asia/Shanghai` (WIB + 1 jam). Aplikasi sendiri tetap memakai
`Asia/Jakarta` dari `config/app.php`. Agar jam di log sama dengan WIB:

```bash
sudo timedatectl set-timezone Asia/Jakarta
```

---

## Bagian P — Masalah umum di Sumopod

| Gejala | Penyebab & solusi |
|---|---|
| `composer install`: `symfony/... requires php >=8.4.1` | OS masih Ubuntu 24.04 → ganti ke 26.04 ([C3](#c3-terlanjur-memilih-ubuntu-2404-ganti-os)) |
| `Permission denied, please try again.` saat SSH | Password salah, atau login dengan `root@` → pakai `ubuntu@IP_VPS`. Lupa password: **Reset Password** di halaman VPS |
| `WARNING: REMOTE HOST IDENTIFICATION HAS CHANGED!` | Wajar setelah **Change OS** atau reset VPS → 💻 `ssh-keygen -R IP_VPS`, lalu SSH lagi |
| `kex_exchange_identification: Connection reset by peer` | Gangguan sementara, terjadi sekali saat deploy percobaan → tunggu 1 menit, lalu ulangi |
| `nslookup`: `Server failed` | Belum ada record di **DNS Management**, atau baru dibuat → buat A record ([D3](#d3-buat-a-record)), tunggu 5–10 menit |
| GitHub: `Deploy keys are disabled for this repository` | Organisasi mematikan deploy key → aktifkan di pengaturan organisasi ([H2b](#h2b-jika-repo-privat-memakai-deploy-key)) |
| `git@github.com: Permission denied (publickey)` | Deploy key belum ditambahkan atau terpotong saat disalin → ulangi H2b |
| Swap jadi 4 GB | Swap ditambah lagi padahal sudah ada → tidak berbahaya, tetapi tidak perlu (E5) |
| nano: `[ Error writing ... Permission denied ]` | File di `/etc` dibuka tanpa `sudo` → keluar tanpa menyimpan (`Ctrl+X`, `N`), ulangi dengan `sudo nano` |
| `sudo nginx -t`: `unexpected end of file` / `unknown directive` | Isi config terpotong saat ditempel → `sudo nano /etc/nginx/sites-available/tiket-event`, cocokkan dengan K1 |
| `bash: /home/ubuntu/deploy.sh: No such file or directory` | Skrip deploy belum dibuat → buat dulu ([O1](#o1-deploy-ulang-setelah-ada-perubahan-kode)) |
| `sudo certbot renew --dry-run` diam beberapa menit | Normal jika dijalankan lewat skrip tanpa terminal (Certbot menunggu acak sampai 8 menit). Dari terminal biasa langsung berjalan |
| Masalah lain (502, 404 saat refresh, 413, email tidak terkirim, dll.) | Lihat [tabel masalah umum panduan DigitalOcean](P10b-deploy-vps.md#bagian-o--masalah-umum-dan-solusinya) |

---

## 🧑‍🏫 Catatan Mengajar (Sumopod)

- **Sehari sebelumnya:** top up kredit, beli VPS (pastikan Ubuntu 26.04) dan domain, buat A record, lalu kerjakan Bagian
  E–F (±15 menit). Waktu kelas bisa fokus ke Bagian G–N (±60 menit termasuk penjelasan).
- Mulai demo dengan tabel "laptop vs VPS" (0.1) dan tabel "bedanya dengan DigitalOcean" (0.3), agar siswa tahu bahwa
  langkah intinya sama di penyedia mana pun.
- Tunjukkan halaman **Configuration** VPS: kesalahan memilih Ubuntu 24.04 adalah jebakan paling umum di Sumopod.
- Di Bagian K, M, dan O siswa membuat file konfigurasi server sendiri dengan nano. Kesalahan yang paling sering: lupa
  `sudo`, atau isi terpotong saat ditempel. `sudo nginx -t` dan `sudo supervisorctl status` langsung menunjukkannya.
- Momen yang paling berkesan untuk ditunjukkan: `nslookup` yang mengembalikan IP VPS, gembok HTTPS setelah Certbot,
  baris `"Veritrans"` di `access.log` saat siswa membayar, lalu scan QR memakai kamera HP.
- Ingatkan siswa: password jangan dikirim lewat chat atau grup. Jika terlanjur, segera ganti dengan `passwd` (password VPS)
  atau `php artisan user:password` (akun aplikasi).

---

⬅️ [P10 (lanjutan) — Panduan Deploy ke VPS DigitalOcean](P10b-deploy-vps.md) · 🏠 [Daftar isi](../../README.md#daftar-isi) · [P11 — Presentasi](P11-presentasi.md) ➡️
