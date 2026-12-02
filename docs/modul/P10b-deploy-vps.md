# P10 (lanjutan) — Panduan Deploy ke VPS DigitalOcean

Panduan ini membawa aplikasi Tiket Event dari laptop sampai **online di internet** dengan alamat sendiri, misalnya
`https://tiket.domainanda.com`. Ditulis untuk **pemula**: setiap langkah menjelaskan perintah apa yang diketik,
**di mana** mengetiknya, apa yang **seharusnya muncul**, dan apa yang dilakukan jika hasilnya berbeda.

| | |
|---|---|
| **Hasil akhir** | `https://tiket.domainanda.com` (React) dan `https://tiket.domainanda.com/api` (Laravel) di satu server |
| **Waktu** | ±2–3 jam untuk pertama kali, belum termasuk menunggu DNS aktif |
| **Biaya** | Droplet DigitalOcean 2 GB: $12/bulan, ditagih per detik (2 hari demo ≈ $1). Domain dibeli terpisah, atau pakai alamat gratis untuk demo ([C6](#c6-jalur-3--tanpa-membeli-domain)) |
| **Server** | Ubuntu 26.04 LTS: PHP 8.5, Node.js 24, MySQL 8.4, Nginx 1.28 |

> ✅ **Sudah digladi.** Semua perintah di VPS (Bagian D–N) dijalankan pada VPS tiruan Ubuntu 26.04.1, dan contoh
> "hasil yang diharapkan" di panduan ini diambil dari gladi tersebut. Yang tidak bisa digladi: tampilan panel
> DigitalOcean dan GitHub, DNS, penerbitan sertifikat HTTPS sungguhan, dan webhook Midtrans lewat internet.
> Jika tampilan panel sedikit berbeda, cari menu dengan nama yang sama.

> Memakai **Sumopod** (penyedia lokal, bayar dengan rupiah)? Ikuti [Panduan Deploy ke VPS Sumopod](P10c-deploy-sumopod.md).
> Panduan itu sudah dipraktikkan di VPS sungguhan sampai pembayaran Midtrans berhasil.

## Daftar isi

- [Bagian 0 — Sebelum mulai](#bagian-0--sebelum-mulai)
- [Bagian A — Siapkan kode di GitHub](#bagian-a--siapkan-kode-di-github)
- [Bagian B — Buat Droplet di DigitalOcean](#bagian-b--buat-droplet-di-digitalocean)
- [Bagian C — Arahkan domain ke Droplet](#bagian-c--arahkan-domain-ke-droplet)
- [Bagian D — Masuk ke server dan amankan](#bagian-d--masuk-ke-server-dan-amankan)
- [Bagian E — Pasang software](#bagian-e--pasang-software)
- [Bagian F — Buat database](#bagian-f--buat-database)
- [Bagian G — Ambil kode dari GitHub](#bagian-g--ambil-kode-dari-github)
- [Bagian H — Siapkan backend Laravel](#bagian-h--siapkan-backend-laravel)
- [Bagian I — Build frontend React](#bagian-i--build-frontend-react)
- [Bagian J — Konfigurasi Nginx](#bagian-j--konfigurasi-nginx)
- [Bagian K — Pasang HTTPS gratis](#bagian-k--pasang-https-gratis)
- [Bagian L — Queue worker dan scheduler](#bagian-l--queue-worker-dan-scheduler)
- [Bagian M — Uji aplikasi online](#bagian-m--uji-aplikasi-online)
- [Bagian N — Perawatan setelah online](#bagian-n--perawatan-setelah-online)
- [Bagian O — Masalah umum dan solusinya](#bagian-o--masalah-umum-dan-solusinya)
- [🧑‍🏫 Catatan Mengajar (deploy)](#-catatan-mengajar-deploy)

---

## Bagian 0 — Sebelum mulai

### 0.1 Gambaran besar

Di laptop, aplikasi dijalankan dengan beberapa terminal (`php artisan serve`, `npm run dev`, `queue:work`, ngrok).
Di server, setiap terminal itu digantikan program yang berjalan sendiri di latar belakang:

```mermaid
flowchart LR
    subgraph VPS [Droplet Ubuntu 26.04]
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

| Di laptop (development) | Di VPS (production) |
|---|---|
| `php artisan serve` | **Nginx + PHP-FPM** |
| `npm run dev` | `npm run build` → file statis di `frontend/dist`, dilayani Nginx |
| Terminal `php artisan queue:work` | **Supervisor**: worker hidup terus dan menyala lagi jika mati |
| Terminal `php artisan schedule:work` | **cron**: `schedule:run` setiap menit |
| ngrok | Domain sendiri + **HTTPS gratis** (Certbot / Let's Encrypt) |
| `.env` dengan `APP_DEBUG=true` | `.env` dengan `APP_ENV=production`, `APP_DEBUG=false` |
| MySQL Laragon (`root` tanpa password) | User MySQL khusus aplikasi dengan password kuat |

### 0.2 Istilah yang perlu diketahui

| Istilah | Artinya |
|---|---|
| **VPS / Droplet** | Komputer Linux sewaan di data center yang menyala 24 jam. Di DigitalOcean, VPS disebut **Droplet** |
| **IP publik** | Alamat angka server di internet, mis. `203.0.113.10` |
| **Domain & DNS** | Nama yang mudah diingat (`tiket.domainanda.com`). DNS adalah "buku telepon" yang menerjemahkan nama itu ke IP |
| **A record** | Satu baris di DNS yang berbunyi "nama ini → IP ini" |
| **Registrar & nameserver** | Registrar = tempat membeli domain. Nameserver = tempat record DNS domain disimpan dan diatur (lihat [C1](#c1-cara-kerja-dns-singkat)) |
| **SSH** | Cara masuk ke terminal server dari laptop, lewat perintah `ssh` |
| **root** | User super di Linux, boleh melakukan apa saja. Dipakai seperlunya saja |
| **sudo** | Awalan perintah agar user biasa menjalankan perintah sebagai root. Meminta password user tersebut |
| **apt** | "Play Store"-nya Ubuntu: untuk memasang program |
| **Nginx** | Web server: menerima request dari browser lalu memberikan file React atau meneruskannya ke PHP |
| **PHP-FPM** | Program yang menjalankan kode PHP (Laravel) untuk Nginx |
| **Supervisor** | Penjaga proses: menjalankan `queue:work` terus-menerus dan menyalakannya lagi jika mati |
| **cron** | Penjadwal Linux: menjalankan perintah pada waktu tertentu (di sini setiap menit) |
| **HTTPS / SSL** | Koneksi terenkripsi (ikon gembok). Sertifikatnya gratis dari Let's Encrypt lewat program **Certbot** |
| **ufw** | Firewall sederhana di Ubuntu: mengatur port mana yang boleh diakses dari internet |
| **nano** | Editor teks di terminal, dipakai untuk mengubah file seperti `.env` |
| **Deploy key** | Kunci SSH yang memberi izin server membaca satu repo GitHub (untuk repo privat) |

### 0.3 Yang perlu disiapkan

- [ ] Laptop Windows 10/11 dengan **PowerShell** atau **Windows Terminal** (`ssh` sudah terpasang bawaan)
- [ ] Akun **DigitalOcean** dengan kartu kredit/debit atau PayPal untuk pembayaran
- [ ] **Domain** yang DNS-nya bisa Anda atur (beli di registrar mana pun, mis. `domainanda.com`). Belum punya? Untuk
  demo bisa memakai alamat gratis, lihat [C6](#c6-jalur-3--tanpa-membeli-domain)
- [ ] Kode proyek sudah ada di **GitHub** (publik atau privat)
- [ ] **Midtrans Sandbox**: Merchant ID, Client Key, Server Key (Dashboard Midtrans → Settings → Access Keys)
- [ ] **Mailtrap**: username & password SMTP (Mailtrap → Email Testing → Inbox → SMTP Settings)

### 0.4 Lembar catatan

Salin tabel ini ke Notepad dan isi sambil mengikuti panduan. Hampir semua langkah membutuhkan salah satu nilai di sini.
**Jangan** simpan lembar ini di repo GitHub.

| Nama | Contoh | Nilai Anda |
|---|---|---|
| IP Droplet | `203.0.113.10` | |
| Domain aplikasi | `tiket.domainanda.com` | |
| Tempat DNS diatur (nameserver) | Cloudflare / DigitalOcean / panel registrar (Bagian C) | |
| Password `root` Droplet | (dibuat di Bagian B) | |
| Password user `deploy` | (dibuat di Bagian D) | |
| Password database `tiket` | (dibuat di Bagian F) | |
| Password baru akun `admin@tiket.test` | (dibuat di Bagian H) | |
| Alamat repo GitHub | `github.com/NAMA-AKUN/NAMA-REPO` | |
| Midtrans: Merchant ID / Client Key / Server Key | `G…` / `SB-Mid-client-…` / `SB-Mid-server-…` | |
| Mailtrap: username / password | | |

### 0.5 Cara membaca panduan ini

**Di mana perintah diketik.** Setiap blok perintah diberi tanda:

- 💻 **Laptop** — PowerShell di laptop Anda. Prompt-nya seperti `PS C:\Users\nama>`
- 🖥️ **VPS (root)** — terminal server sebagai root. Prompt-nya `root@tiket-vps:~#`
- 🖥️ **VPS (deploy)** — terminal server sebagai user `deploy`. Prompt-nya `deploy@tiket-vps:~$`

Prompt (`PS C:\...>`, `root@...#`, `deploy@...$`) **tidak ikut diketik**. Ketik hanya perintahnya.

**Yang harus diganti.** Tulisan berikut adalah contoh dan harus diganti dengan nilai dari lembar catatan:

| Tulisan di panduan | Ganti dengan |
|---|---|
| `IP_VPS` | IP Droplet Anda |
| `tiket.domainanda.com` | Domain aplikasi Anda |
| `NAMA-AKUN/NAMA-REPO` | Pemilik dan nama repo GitHub, mis. `Coding-Bootcamp-2026/tiket-event` |
| `PASSWORD_DB` | Password database dari Bagian F |

**Tips terminal:**

- **Menempel (paste)** di PowerShell/Windows Terminal: klik kanan atau `Ctrl+V`. **Menyalin**: blok teks dengan mouse,
  lalu `Ctrl+C` atau klik kanan.
- Blok perintah yang berisi beberapa baris boleh ditempel sekaligus, kecuali ditulis "satu per satu".
- Saat mengetik **password SSH**, layar **tidak menampilkan apa pun** (bukan error). Ketik saja lalu tekan Enter.
  Saat `sudo` meminta password, yang tampil adalah tanda `*`.
- Tekan panah atas `↑` untuk memanggil perintah sebelumnya.
- `Ctrl+C` menghentikan perintah yang sedang berjalan.
- Setiap langkah ada **hasil yang diharapkan**. Jika hasilnya berbeda, berhenti dulu dan cocokkan dengan
  [Bagian O — Masalah umum](#bagian-o--masalah-umum-dan-solusinya). Jangan lanjut ke langkah berikutnya.

**Cara memakai nano** (editor teks di terminal):

| Tombol | Fungsi |
|---|---|
| Panah `↑ ↓ ← →` | Memindahkan kursor (mouse tidak bisa dipakai untuk memindahkan kursor) |
| `Ctrl+W` | Mencari teks, mis. ketik `APP_ENV` lalu Enter |
| `Backspace` / `Delete` | Menghapus karakter |
| Klik kanan / `Ctrl+V` | Menempel teks dari laptop |
| `Ctrl+O`, lalu `Enter` | **Menyimpan** file |
| `Ctrl+X` | Keluar. Jika ditanya *Save modified buffer?*, tekan `Y` lalu `Enter` |

Jika file yang dibuka belum ada, nano menampilkan layar kosong dan file baru dibuat saat disimpan. Cara ini dipakai
untuk membuat file konfigurasi server di Bagian J, L, dan N.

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

**Belum punya repo GitHub?** Buat repo kosong di GitHub (tanpa README, .gitignore, atau license), lalu:

```powershell
git init -b main
git add .
git status
git commit -m "Final project Tiket Event"
git remote add origin https://github.com/NAMA-AKUN/NAMA-REPO.git
git push -u origin main
```

💡 **Penjelasan:**
- Pastikan `git status` **tidak** menampilkan `.env`, `vendor/`, `node_modules/`, atau `CLAUDE.md`. File `.env`
  diabaikan oleh `.gitignore` di folder `backend` dan `frontend`. `CLAUDE.md` (berisi key) diabaikan oleh `.gitignore`
  di folder utama.
- Proyek tidak perlu berisi file konfigurasi server. Konfigurasi Nginx, Supervisor, cron, dan skrip deploy dibuat
  langsung di VPS dengan nano (Bagian J, L, dan N).
- Repo **publik** paling mudah di-clone. Repo **privat** juga bisa, caranya ada di [Bagian G](#bagian-g--ambil-kode-dari-github).

---

## Bagian B — Buat Droplet di DigitalOcean

### B1. Daftar akun

1. Buka <https://cloud.digitalocean.com/registrations/new> dan daftar (email atau akun Google/GitHub).
2. Verifikasi email, lalu isi metode pembayaran (kartu kredit/debit atau PayPal). DigitalOcean meminta metode pembayaran
   sebelum akun bisa dipakai.
3. Setelah masuk, Anda berada di halaman **Projects**. Project bawaan sudah cukup.

### B2. Membuat Droplet

1. Klik tombol hijau **Create** (kanan atas), lalu pilih **Droplets**.
2. **Choose Region** → pilih **Singapore** (datacenter terdekat dari Indonesia, mis. `SGP1`).
3. **Choose an image** → tab **OS** → pilih **Ubuntu**, lalu di daftar versi pilih **26.04 (LTS) x64**.
4. Jika ada bagian **Choose configuration type**, pilih **Bundled**.
5. **Choose Size**:
   - **Droplet Type**: **Basic** (Shared CPU)
   - **CPU options**: **Regular**
   - Pilih paket **$12/mo** — 2 GB RAM / 1 CPU / 50 GB SSD / 2 TB transfer
6. **Choose Authentication Method** → pilih **Password**, lalu buat **root password** yang kuat (minimal 12 karakter,
   campuran huruf besar, huruf kecil, dan angka). Panel akan memberi tahu jika belum memenuhi syarat.
   **Catat di lembar catatan.**
7. **Backups**: tidak perlu untuk demo (biaya tambahan).
8. **Networking**: biarkan **Public IPv4 address** tercentang. IPv6 tidak perlu.
9. **Monitoring**: centang **Improved Metrics and monitoring** (gratis), agar grafik CPU/RAM terlihat di panel.
10. **Finalize Details**: Quantity **1**, **Hostname** `tiket-vps`, Project biarkan default.
11. Klik **Create Droplet** dan tunggu ±1 menit sampai statusnya hijau.
12. Di daftar **Droplets**, salin alamat **IPv4** (mis. `203.0.113.10`) ke lembar catatan.

💡 **Penjelasan:**
- **Singapore** dipilih agar akses dari Indonesia cepat. **2 GB RAM** cukup untuk Nginx, PHP, MySQL, dan proses build.
- **Password** lebih mudah untuk pemula. Pilihan **SSH Key** lebih aman; jika sudah terbiasa, buat key di laptop dengan
  `ssh-keygen -t ed25519`, lalu tempel isi file `.pub`-nya lewat **New SSH Key**.
- Penagihan dihitung **per detik** dengan batas maksimal harga bulanan. Droplet yang hanya dimatikan (**power off**)
  **tetap ditagih**. Tagihan baru berhenti setelah Droplet di-**Destroy** (lihat [N5](#n5-menghapus-droplet-agar-tagihan-berhenti)).

### B3. Cadangan jika SSH bermasalah: Web Console

Jika nanti `ssh` dari laptop gagal (mis. salah mengatur firewall), server tetap bisa dibuka dari browser:
**Droplets** → klik nama Droplet → tombol **Web Console** (atau **Actions → Connect**). Terminal akan terbuka di tab
browser dan bisa dipakai seperti SSH biasa.

---

## Bagian C — Arahkan domain ke Droplet

**Tujuan:** saat orang membuka `tiket.domainanda.com`, DNS mengarahkannya ke IP Droplet. Bagian ini cukup dikerjakan
**sekali** dan hanya membutuhkan IP Droplet dari Bagian B.

> ⏱️ **Kerjakan sedini mungkin.** Perubahan DNS butuh waktu untuk aktif: beberapa menit untuk A record baru, dan bisa
> beberapa jam jika nameserver diganti. Sambil menunggu, Bagian D–J tetap bisa dikerjakan. DNS **wajib** sudah aktif
> sebelum Bagian K (HTTPS).

### C1. Cara kerja DNS (singkat)

Browser tidak mengerti nama domain; ia butuh IP. Setiap kali alamat dibuka, browser bertanya dulu ke DNS:

```mermaid
sequenceDiagram
    participant B as Browser
    participant R as DNS resolver (ISP atau 8.8.8.8)
    participant N as Nameserver domain Anda
    participant V as Droplet 203.0.113.10
    B->>R: Berapa IP tiket.domainanda.com?
    R->>N: Berapa IP tiket.domainanda.com?
    N-->>R: A record → 203.0.113.10
    R-->>B: 203.0.113.10 (disimpan selama TTL)
    B->>V: Buka halaman tiket.domainanda.com
```

| Istilah | Artinya | Contoh |
|---|---|---|
| **Registrar** | Tempat Anda **membeli** domain dan membayar perpanjangannya setiap tahun | Hostinger, Rumahweb, Domainesia, Namecheap, Cloudflare |
| **Nameserver** | Server yang **menyimpan** semua record DNS domain Anda. Pilihannya diatur di registrar | `ns1.digitalocean.com`, `kim.ns.cloudflare.com` |
| **Record DNS** | Isi "buku telepon": **A** (nama → IPv4), **AAAA** (nama → IPv6), **CNAME** (nama → nama lain), **MX** (email) | `tiket` → `203.0.113.10` |
| **TTL** | Berapa detik jawaban DNS boleh disimpan (cache) sebelum ditanyakan lagi | `300` = 5 menit |

> ⚠️ **Aturan terpenting:** record harus dibuat di panel milik **nameserver yang sedang aktif**. Kesalahan pemula yang
> paling sering: membuat A record di panel registrar, padahal nameserver domain sudah diarahkan ke tempat lain
> (Cloudflare, hosting lama, dan sebagainya). Record seperti itu tidak akan pernah dipakai. Karena itu, cek dulu
> nameserver domain Anda di [C3](#c3-cek-nameserver-domain-anda).

### C2. Pilih jalur

| Kondisi Anda | Jalur | Lama aktif |
|---|---|---|
| Sudah punya domain, dan DNS-nya ingin tetap diatur di tempat yang sekarang (registrar atau Cloudflare) | **Jalur 1** — tambah A record di panel itu ([C4](#c4-jalur-1--tambah-a-record-di-panel-dns-yang-aktif)) | Beberapa menit |
| Domain baru (belum dipakai untuk website atau email lain), dan ingin semuanya diatur dari panel DigitalOcean | **Jalur 2** — pindahkan DNS ke DigitalOcean ([C5](#c5-jalur-2--pindahkan-dns-ke-digitalocean)) | 30 menit – beberapa jam |
| Belum punya domain, atau DNS belum aktif saat kelas dimulai | **Jalur 3** — alamat gratis `sslip.io` / `nip.io` ([C6](#c6-jalur-3--tanpa-membeli-domain)) | Langsung |

**Rekomendasi untuk kelas:** beli domain murah (mis. `.my.id`, biasanya belasan sampai puluhan ribu rupiah per tahun),
lalu pakai **Jalur 1** karena paling cepat aktif. Siapkan Jalur 3 sebagai cadangan jika DNS belum aktif saat kelas.
DigitalOcean **tidak menjual domain**, jadi domain tetap dibeli di registrar, termasuk untuk Jalur 2.

### C3. Cek nameserver domain Anda

Langkah ini untuk Jalur 1 dan 2. Pakai **domain utama** (tanpa `tiket.`).

💻 **Laptop:**

```powershell
nslookup -type=NS domainanda.com 8.8.8.8
```

Contoh hasil untuk domain yang DNS-nya diatur di Cloudflare:

```text
Server:  dns.google
Address:  8.8.8.8

Non-authoritative answer:
domainanda.com  nameserver = kim.ns.cloudflare.com
domainanda.com  nameserver = walt.ns.cloudflare.com
```

Lihat **akhiran** nama nameserver untuk mengetahui panel mana yang dipakai:

| Nameserver berakhiran | DNS diatur di | Menu untuk menambah record |
|---|---|---|
| `ns.cloudflare.com` | Cloudflare | pilih domain → **DNS** → **Records** |
| `digitalocean.com` | DigitalOcean | **Networking** → **Domains** (Jalur 2) |
| `dns-parking.com` | Hostinger | hPanel → **Domains** → pilih domain → **DNS / Nameservers** |
| `registrar-servers.com` | Namecheap | **Domain List** → **Manage** → **Advanced DNS** |
| `domaincontrol.com` | GoDaddy | pilih domain → **DNS** |
| Lainnya | Registrar atau hosting yang namanya ada di nameserver itu | Cari menu **DNS**, **DNS Management**, **Kelola DNS**, atau **Zone Editor** (cPanel) |

> Muncul `Non-existent domain`? Periksa ejaan domain. Domain yang baru dibeli kadang butuh beberapa jam sampai aktif.

### C4. Jalur 1 — Tambah A record di panel DNS yang aktif

1. Masuk ke panel sesuai tabel C3, pilih domain, lalu buka menu DNS-nya.
2. **Periksa record yang sudah ada.** Jika sudah ada record bernama `tiket` dengan tipe A, AAAA, atau CNAME, hapus dulu:
   - CNAME tidak boleh berdampingan dengan A untuk nama yang sama.
   - AAAA (IPv6) yang mengarah ke server lain membuat Certbot di Bagian K gagal, karena Let's Encrypt selalu mencoba
     IPv6 lebih dulu.
   - Record bawaan untuk `@` dan `www` (mis. halaman parkir dari registrar) **biarkan saja**. Record itu tidak
     mengganggu `tiket`.
3. Tambahkan record baru:

   | Kolom | Isi |
   |---|---|
   | Type | `A` |
   | Name | `tiket` (hasilnya `tiket.domainanda.com`) |
   | Value | IP Droplet, mis. `203.0.113.10` |
   | TTL | `300`, atau biarkan default |

4. Simpan (**Save**, **Add record**, atau **Simpan**).

Nama kolom di setiap panel berbeda-beda, tetapi artinya sama:

| Isi | Nama kolom yang mungkin dipakai |
|---|---|
| `A` | Type, Record type, Tipe |
| `tiket` | Name, Host, Hostname, Nama |
| IP Droplet | Value, Points to, IPv4 address, Content, Address, Target |
| `300` | TTL (kadang berupa pilihan seperti *5 min* atau *Auto*) |

💡 **Penjelasan:**
- Di kolom **Name**, kebanyakan panel otomatis menambahkan `.domainanda.com`, jadi cukup ketik `tiket`. Jika panel
  menampilkan pratinjau `tiket.domainanda.com.domainanda.com`, berarti Anda mengetik nama lengkap. Hapus bagian
  `.domainanda.com`.
- Ingin memakai domain utama (`domainanda.com`) tanpa `tiket`? Ubah record A bernama `@` yang sudah ada agar mengarah ke
  IP Droplet, lalu pakai `domainanda.com` di seluruh panduan ini.

> **Memakai Cloudflare?** **DNS** → **Records** → **Add record** → Type `A`, Name `tiket`, IPv4 address = IP Droplet,
> **Proxy status: DNS only** (ikon awan abu-abu), TTL `Auto` → **Save**. Jika awannya oranye (*Proxied*), Cloudflare
> berdiri di antara browser dan Droplet: `nslookup` akan menampilkan IP Cloudflare, bukan IP Droplet, dan pemasangan
> HTTPS di Bagian K menjadi lebih rumit.

### C5. Jalur 2 — Pindahkan DNS ke DigitalOcean

Domain tetap dibeli dan diperpanjang di registrar. Yang dipindah ke DigitalOcean hanya "buku telepon"-nya.

> ⚠️ Setelah nameserver diganti, **semua record di panel lama berhenti dipakai**. Jika domain sudah dipakai untuk
> website atau email (record MX), buat ulang record tersebut di DigitalOcean, atau pakai Jalur 1 saja. Domain yang
> dibeli di **Cloudflare Registrar** tidak bisa diganti nameserver-nya, jadi pakai Jalur 1 di Cloudflare.

**Langkah 1 — Tambahkan domain di DigitalOcean**

1. Di menu kiri panel DigitalOcean, klik **Networking**, lalu tab **Domains**.
2. Klik **Add a domain**. Isi kolom **Domain** dengan domain utama, mis. `domainanda.com` (tanpa `tiket.` dan tanpa
   `https://`). Biarkan **Project** default, lalu klik **Add domain**.
3. Halaman record domain terbuka. DigitalOcean otomatis membuat tiga record **NS** (`ns1`, `ns2`, `ns3.digitalocean.com`).
   Biarkan saja.

**Langkah 2 — Buat A record**

1. Di halaman domain tadi, pilih jenis record **A**.
2. **HOSTNAME**: `tiket`
3. **WILL DIRECT TO**: pilih Droplet `tiket-vps` dari daftar. IP-nya terisi otomatis.
4. **TTL**: biarkan nilai bawaan.
5. Klik **Create Record**. Record baru muncul di daftar di bawahnya.

**Langkah 3 — Ganti nameserver di registrar**

1. Masuk ke panel registrar → pilih domain → menu **Nameservers** (nama lain: *Change nameservers*, *Custom nameservers*,
   *Ubah Nameserver*).
2. Pilih opsi nameserver **custom** (memakai nameserver sendiri), lalu isi:

   ```text
   ns1.digitalocean.com
   ns2.digitalocean.com
   ns3.digitalocean.com
   ```

   Hapus nameserver lama. Jika ada kolom ke-4 atau ke-5, kosongkan.
3. Simpan.

Langkah 1–2 sengaja dikerjakan lebih dulu, agar A record sudah siap begitu nameserver baru aktif.

**Langkah 4 — Tunggu dan cek nameserver**

💻 **Laptop:**

```powershell
nslookup -type=NS domainanda.com 8.8.8.8
```

Hasil yang diharapkan:

```text
Server:  dns.google
Address:  8.8.8.8

Non-authoritative answer:
domainanda.com  nameserver = ns1.digitalocean.com
domainanda.com  nameserver = ns2.digitalocean.com
domainanda.com  nameserver = ns3.digitalocean.com
```

Biasanya butuh 30 menit sampai beberapa jam (registrar sering menulis "hingga 24–48 jam"). Jika yang tampil masih
nameserver lama, tunggu lalu ulangi. Setelah nameserver DigitalOcean muncul, lanjut ke [C7](#c7-cek-apakah-dns-sudah-aktif).

### C6. Jalur 3 — Tanpa membeli domain

`sslip.io` dan `nip.io` adalah layanan DNS gratis yang menjawab dengan IP yang **tertulis di nama itu sendiri**. Tidak
perlu mendaftar, tidak ada yang perlu diatur, dan langsung aktif. Tulis IP Droplet dengan **tanda minus** sebagai pengganti titik:

| IP Droplet | Domain aplikasi |
|---|---|
| `203.0.113.10` | `203-0-113-10.sslip.io` |
| (cadangan) | `203-0-113-10.nip.io` |

1. Tulis domain ini di lembar catatan sebagai **Domain aplikasi**, lalu pakai di semua tempat yang tertulis
   `tiket.domainanda.com`.
2. Cek dari laptop:

   💻 **Laptop:**

   ```powershell
   nslookup 203-0-113-10.sslip.io 8.8.8.8
   ```

   Hasil yang diharapkan:

   ```text
   Server:  dns.google
   Address:  8.8.8.8

   Non-authoritative answer:
   Name:    203-0-113-10.sslip.io
   Address:  203.0.113.10
   ```

3. Certbot di Bagian K bisa menerbitkan sertifikat HTTPS untuk nama ini seperti domain biasa.

Kekurangannya:

- Alamatnya kurang rapi untuk portofolio, dan bergantung pada layanan pihak ketiga.
- Jika Droplet dibuat ulang, IP berubah sehingga domain ikut berubah. Lihat cara mengganti domain di bawah.

**Mengganti domain di kemudian hari** (IP berubah, atau pindah dari `sslip.io` ke domain asli):

1. `backend/.env`: ubah `APP_URL`, `FRONTEND_URL`, dan `MIDTRANS_NOTIFICATION_URL` ([H3](#h3-isi-file-env)), lalu
   jalankan perintah di [N2](#n2-mengubah-env).
2. `frontend/.env`: ubah `VITE_API_URL` ([Bagian I](#bagian-i--build-frontend-react)), lalu `npm run build`.
3. Buat ulang config Nginx dari awal, karena Certbot sudah menambahkan baris untuk domain lama: hapus file lama dengan
   `sudo rm /etc/nginx/sites-available/tiket-event`, ulangi [J1](#j1-pasang-konfigurasi) dengan domain baru, lalu
   `sudo nginx -t` dan `sudo systemctl reload nginx`.
4. Ulangi [Bagian K](#bagian-k--pasang-https-gratis) (Certbot) untuk domain baru.
- Jika Certbot menolak dengan pesan `too many certificates already issued`, kuota mingguan untuk nama itu sedang
  penuh. Pakai layanan yang satunya (`sslip.io` ↔ `nip.io`).

### C7. Cek apakah DNS sudah aktif

💻 **Laptop:**

```powershell
nslookup tiket.domainanda.com 8.8.8.8
```

Hasil yang diharapkan (baris `Address` terakhir berisi IP Droplet):

```text
Server:  dns.google
Address:  8.8.8.8

Non-authoritative answer:
Name:    tiket.domainanda.com
Address:  203.0.113.10
```

Cara membaca hasilnya:

| Hasil | Artinya | Yang dilakukan |
|---|---|---|
| `Address:` berisi IP Droplet | ✅ DNS aktif | Lanjut. Boleh diulang dengan `1.1.1.1` sebagai pengganti `8.8.8.8` untuk memastikan |
| `*** dns.google can't find tiket.domainanda.com: Non-existent domain` | Record belum ada atau belum tersebar | Periksa ejaan **Name**, tunggu 5–30 menit, lalu ulangi. Masih gagal setelah 1 jam? Kemungkinan record dibuat di panel yang salah (cek C3) |
| Hanya `Name:` tanpa baris `Address` | Nama ada, tetapi tidak punya A record | Pastikan **Type** record-nya `A` |
| IP lain, bukan IP Droplet | Record lama, salah ketik IP, atau Cloudflare masih *Proxied* | Perbaiki record. Di Cloudflare, pilih **DNS only** |
| `Addresses:` berisi alamat IPv6 (ada tanda `:`) | Ada record AAAA untuk nama ini | Hapus record AAAA bernama `tiket` |

💡 **Penjelasan:**
- Jawaban "tidak ada" juga disimpan di cache, kadang sampai 1 jam. Jadi jangan bolak-balik mengecek **sebelum** record
  dibuat.
- `nslookup` sudah benar, tetapi browser masih membuka halaman lama? Bersihkan cache DNS laptop dengan `ipconfig /flushdns`
  di PowerShell, lalu tutup dan buka lagi browsernya.
- Ingin melihat hasil dari banyak negara sekaligus? Buka <https://dnschecker.org>, isi domain, dan pilih tipe `A`.
- Setelah Nginx terpasang di Bagian E, DNS juga bisa dicek dari browser (lihat [E3](#e3-cek-hasil-pemasangan)).

---

## Bagian D — Masuk ke server dan amankan

### D1. Login pertama sebagai root

💻 **Laptop:**

```powershell
ssh root@IP_VPS
```

Saat pertama kali, SSH menanyakan apakah server ini bisa dipercaya. Ketik `yes` lalu Enter, kemudian ketik password root
(tidak terlihat saat diketik). Angka fingerprint di server Anda pasti berbeda:

```text
The authenticity of host '203.0.113.10 (203.0.113.10)' can't be established.
ED25519 key fingerprint is: SHA256:BhTy1xXUv9QDQq2METWncCTmx+YFVq82RCzww/xBue0
This key is not known by any other names.
Are you sure you want to continue connecting (yes/no/[fingerprint])? yes
Warning: Permanently added '203.0.113.10' (ED25519) to the list of known hosts.
root@203.0.113.10's password:
Welcome to Ubuntu 26.04.1 LTS (GNU/Linux ... x86_64)
...
root@tiket-vps:~#
```

Hasil yang diharapkan: prompt berubah menjadi `root@tiket-vps:~#`. Mulai sekarang perintah diketik **di server**.

> `Connection timed out` → IP salah atau Droplet belum selesai dibuat. `Permission denied, please try again.` → password
> salah (perhatikan huruf besar/kecil).

### D2. Perbarui sistem

🖥️ **VPS (root):**

```bash
apt update && apt upgrade -y
```

Tunggu sampai prompt `root@tiket-vps:~#` muncul lagi (1–5 menit). Jika di tengah proses muncul layar ungu/biru:

- *A new version of configuration file ... is available* → pilih **keep the local version currently installed**, lalu Enter.
- *Pending kernel upgrade* atau *Which services should be restarted?* → cukup tekan **Enter** (OK).

Jika setelah selesai ada tulisan `*** System restart required ***`, restart server lalu login lagi setelah ±1 menit:

```bash
reboot
```

### D3. Buat user `deploy`

Bekerja sebagai root setiap hari berbahaya, karena satu salah ketik bisa merusak sistem. Kita buat user biasa bernama `deploy`.

🖥️ **VPS (root):**

```bash
adduser deploy
```

Isi password baru dua kali (tidak terlihat saat diketik, **catat di lembar catatan**), lalu tekan **Enter** lima kali
untuk melewati Full Name dan seterusnya, dan jawab `Y`:

```text
New password:
Retype new password:
passwd: password updated successfully
Changing the user information for deploy
Enter the new value, or press ENTER for the default
	Full Name []:
	Room Number []:
	Work Phone []:
	Home Phone []:
	Other []:
Is the information correct? [Y/n] Y
```

Beri izin `sudo`, lalu cek:

```bash
usermod -aG sudo deploy
groups deploy
```

Hasil yang diharapkan:

```text
deploy : deploy sudo users
```

### D4. Nyalakan firewall

🖥️ **VPS (root):**

```bash
ufw allow OpenSSH
ufw allow http
ufw allow https
ufw enable
```

Setiap `ufw allow` membalas `Rules updated` dan `Rules updated (v6)`. Saat `ufw enable`, jawab `y`:

```text
Command may disrupt existing ssh connections. Proceed with operation (y|n)? y
Firewall is active and enabled on system startup
```

Cek hasilnya:

```bash
ufw status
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

> ⚠️ **Wajib** ada baris `OpenSSH ALLOW` sebelum `ufw enable`. Jika lupa, SSH akan terputus; buka
> [Web Console](#b3-cadangan-jika-ssh-bermasalah-web-console) lalu jalankan `ufw allow OpenSSH`.

### D5. Tambah swap (memori cadangan)

`composer install` dan `npm run build` bisa kehabisan RAM di server 2 GB. Swap adalah memori cadangan di disk.

🖥️ **VPS (root):**

```bash
fallocate -l 2G /swapfile
chmod 600 /swapfile
mkswap /swapfile
swapon /swapfile
echo '/swapfile none swap sw 0 0' >> /etc/fstab
free -h
```

Hasil yang diharapkan: baris `Swap:` menunjukkan total `2.0Gi`.

### D6. Login ulang sebagai `deploy`

🖥️ **VPS (root):**

```bash
exit
```

💻 **Laptop:**

```powershell
ssh deploy@IP_VPS
```

Masukkan password user `deploy`. Prompt berubah menjadi `deploy@tiket-vps:~$`. Cek bahwa `sudo` berfungsi:

```bash
sudo whoami
```

```text
[sudo: authenticate] Password: ***************
root
```

Mulai Bagian E, **semua perintah dijalankan sebagai `deploy`**. Jika ada `sudo`, password yang diminta adalah password
user `deploy` (bukan root).

---

## Bagian E — Pasang software

### E1. Tambahkan sumber Node.js 24

🖥️ **VPS (deploy):**

```bash
curl -fsSL https://deb.nodesource.com/setup_24.x | sudo bash -
```

Hasil yang diharapkan: di akhir muncul tulisan `To install Node.js, run: apt install nodejs -y`. Perintahnya belum perlu
dijalankan, karena sudah termasuk di langkah berikut.

### E2. Pasang semua program

🖥️ **VPS (deploy):**

```bash
sudo apt install -y \
  nginx mysql-server \
  php-fpm php-cli php-mysql php-mbstring php-xml php-curl php-zip php-bcmath php-intl \
  composer nodejs git unzip acl supervisor cron \
  certbot python3-certbot-nginx
```

Proses ini 2–5 menit. Tunggu sampai prompt muncul lagi.

| Program | Fungsi |
|---|---|
| `nginx` | Web server: melayani file React dan meneruskan `/api` ke PHP |
| `mysql-server` | Database |
| `php-fpm` + ekstensi | Menjalankan Laravel (`php-mysql` untuk MySQL, `php-curl` untuk Midtrans, dll.) |
| `composer` | Memasang dependency PHP |
| `nodejs` | Build React (`npm` ikut terpasang) |
| `git`, `unzip` | Mengambil kode dari GitHub; `unzip` dipakai Composer |
| `acl` | Memberi izin tulis folder untuk dua user sekaligus (Bagian H) |
| `supervisor` | Menjaga queue worker tetap hidup |
| `cron` | Menjalankan scheduler setiap menit |
| `certbot`, `python3-certbot-nginx` | Sertifikat HTTPS gratis dari Let's Encrypt |

### E3. Cek hasil pemasangan

🖥️ **VPS (deploy):**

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
PHP version 8.5.4 (/usr/bin/php8.5)
Run the "diagnose" command to get more detailed diagnostics output.
Composer version 2.9.5 2026-01-29 11:40:53
mysql  Ver 8.4.13-0ubuntu0.26.04.2 for Linux on x86_64 ((Ubuntu))
nginx version: nginx/1.28.3 (Ubuntu)
active
active
active
active
active
```

Yang penting: PHP **8.4 atau lebih baru**, dan perintah terakhir menampilkan `active` **lima kali**.

> Ada `inactive` atau `failed`? Nyalakan layanannya, mis. `sudo systemctl enable --now nginx`, lalu cek lagi.

**Tes dari browser.** 💻 Di laptop, buka `http://IP_VPS`. Halaman **Welcome to nginx!** harus tampil. Artinya Nginx
berjalan dan firewall sudah membuka port 80. Jika DNS sudah aktif ([C7](#c7-cek-apakah-dns-sudah-aktif)), buka juga
`http://tiket.domainanda.com`; halamannya harus sama.

- Browser mungkin memperingatkan bahwa koneksi **tidak aman** karena masih `http://`. Itu normal; lanjutkan saja.
  HTTPS baru dipasang di Bagian K.
- IP bisa dibuka tetapi domain tidak → masalah DNS, kembali ke C7.
- Keduanya tidak bisa dibuka → cek `sudo ufw status`: harus ada baris `80/tcp ALLOW` (lihat D4).

---

## Bagian F — Buat database

### F1. Buat password database

🖥️ **VPS (deploy):**

```bash
openssl rand -hex 16
```

Hasilnya 32 karakter acak, mis. `8de057e691a6b2a655df446846843c6a`. Salin ke lembar catatan sebagai `PASSWORD_DB`.
Password ini hanya berisi angka dan huruf a–f, jadi aman ditulis di `.env`.

### F2. Buat database dan user

🖥️ **VPS (deploy):**

```bash
sudo mysql
```

Prompt berubah menjadi `mysql>`. Ketik **satu per satu** (ganti `PASSWORD_DB`; tanda kutip dan titik koma ikut diketik):

```sql
CREATE DATABASE tiket_event;
CREATE USER 'tiket'@'localhost' IDENTIFIED BY 'PASSWORD_DB';
GRANT ALL PRIVILEGES ON tiket_event.* TO 'tiket'@'localhost';
EXIT;
```

Hasil yang diharapkan:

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

### F3. Coba login dengan user baru

🖥️ **VPS (deploy):**

```bash
mysql -u tiket -p -e "SHOW DATABASES;"
```

Masukkan `PASSWORD_DB` saat diminta `Enter password:`. Hasil yang diharapkan: daftar berisi `tiket_event`.

💡 `root` MySQL di Ubuntu masuk lewat `sudo` tanpa password. Aplikasi memakai user `tiket` yang hanya bisa mengakses
database `tiket_event`, sehingga jika password aplikasi bocor, database lain tetap aman.

---

## Bagian G — Ambil kode dari GitHub

### G1. Siapkan folder aplikasi

🖥️ **VPS (deploy):**

```bash
sudo mkdir -p /var/www/tiket-event
sudo chown deploy:deploy /var/www/tiket-event
```

Tidak ada output berarti berhasil.

### G2a. Jika repo **publik**

```bash
git clone https://github.com/NAMA-AKUN/NAMA-REPO.git /var/www/tiket-event
```

Lanjut ke [G3](#g3-cek-hasil-clone).

### G2b. Jika repo **privat** (memakai deploy key)

**1. Buat kunci SSH di server** — 🖥️ **VPS (deploy):**

```bash
ssh-keygen -t ed25519 -C "vps-tiket-event" -N "" -f ~/.ssh/id_ed25519
cat ~/.ssh/id_ed25519.pub
```

Baris terakhir adalah **kunci publik**, satu baris panjang yang diawali `ssh-ed25519`. Salin seluruh baris itu.

```text
ssh-ed25519 AAAAC3NzaC1lZDI1NTE5AAAA...panjang... vps-tiket-event
```

**2. Daftarkan di GitHub** — di browser, buka repo → **Settings** → **Deploy keys** → **Add deploy key**:

- **Title**: `VPS DigitalOcean`
- **Key**: tempel kunci publik tadi
- **Allow write access**: **jangan** dicentang (server cukup membaca)
- Klik **Add key**

Menu **Settings** hanya muncul untuk admin repo. Untuk repo organisasi, minta admin organisasi menambahkannya.

> Muncul *Deploy keys are disabled for this repository*? Organisasi GitHub yang baru dibuat **mematikan deploy key
> secara bawaan**. Owner organisasi harus mengaktifkannya: foto profil → **Organizations** → **Settings** di samping nama
> organisasi → bagian *Access* → **Member privileges** → **Deploy keys** → **Enabled** → **Save**.

**3. Uji koneksi** — 🖥️ **VPS (deploy):**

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

> `git@github.com: Permission denied (publickey).` → deploy key belum ditambahkan, salah repo, atau kuncinya terpotong
> saat disalin.

**4. Clone dengan alamat SSH:**

```bash
git clone git@github.com:NAMA-AKUN/NAMA-REPO.git /var/www/tiket-event
```

### G3. Cek hasil clone

```bash
ls /var/www/tiket-event
```

Hasil yang diharapkan:

```text
README.md  backend  deploy  docs  frontend  ...
```

---

## Bagian H — Siapkan backend Laravel

### H1. Pasang dependency PHP

🖥️ **VPS (deploy):**

```bash
cd /var/www/tiket-event/backend
composer install --no-dev --optimize-autoloader
```

Hasil yang diharapkan: di akhir ada baris-baris `... DONE` dan `packages you are using are looking for funding`.

### H2. Beri izin tulis folder `storage`

🖥️ **VPS (deploy)**, masih di folder `backend`:

```bash
sudo setfacl -R -m u:www-data:rwX -m u:deploy:rwX storage bootstrap/cache
sudo setfacl -dR -m u:www-data:rwX -m u:deploy:rwX storage bootstrap/cache
```

Tidak ada output berarti berhasil.

💡 Ada dua user yang menulis ke `storage/`: `deploy` (saat menjalankan artisan) dan `www-data` (PHP-FPM, worker, cron).
Tanpa langkah ini, file log yang dibuat satu user tidak bisa ditulis user lain, hasilnya error 500 `Permission denied`.
Opsi `-d` membuat izin itu ikut berlaku untuk file baru.

### H3. Isi file `.env`

🖥️ **VPS (deploy):**

```bash
cp .env.example .env
nano .env
```

Ubah baris-baris berikut (cari dengan `Ctrl+W`). Baris lain biarkan apa adanya:

```env
APP_ENV=production
APP_DEBUG=false
APP_URL=https://tiket.domainanda.com
FRONTEND_URL=https://tiket.domainanda.com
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
MIDTRANS_NOTIFICATION_URL=https://tiket.domainanda.com/api/midtrans/notification
```

Simpan dengan `Ctrl+O` → `Enter`, keluar dengan `Ctrl+X`. Lalu cek isinya:

```bash
grep -E "^(APP_ENV|APP_DEBUG|APP_URL|FRONTEND_URL|DB_|MAIL_USERNAME|MIDTRANS_)" .env
```

Hasil yang diharapkan: semua nilai terisi sesuai lembar catatan, dan tidak ada spasi sebelum atau sesudah tanda `=`.
(`DB_CONNECTION`, `DB_HOST`, dan `DB_PORT` ikut tampil; nilai bawaannya sudah benar.)

💡 **Penjelasan:**
- `APP_DEBUG=false` **wajib**. Jika `true`, halaman error menampilkan isi konfigurasi, termasuk Server Key Midtrans.
- `APP_URL` dipakai untuk membentuk URL banner. `FRONTEND_URL` dipakai untuk link di email.
- `MIDTRANS_NOTIFICATION_URL` membuat Midtrans mengirim webhook transaksi dari server ini ke VPS. Notification URL di
  dashboard Midtrans tetap menunjuk ke ngrok laptop, sehingga laptop dan VPS bisa jalan bersamaan dengan satu akun Sandbox.

### H4. Kunci aplikasi, tabel database, dan data demo

🖥️ **VPS (deploy):**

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

`--force` diperlukan karena di mode production Laravel menolak `migrate`/`db:seed` tanpa konfirmasi.

### H5. Ganti password akun demo (wajib)

Seeder membuat akun `admin@tiket.test` dan `budi@tiket.test` dengan password `password`. Di server publik, siapa pun bisa
menebaknya, jadi ganti sekarang.

🖥️ **VPS (deploy):**

```bash
php artisan user:password admin@tiket.test
php artisan user:password budi@tiket.test
```

Ketik password baru (minimal 8 karakter). Yang tampil hanya titik-titik:

```text
 ┌ Password baru untuk admin@tiket.test ────────────────────────┐
 │ ••••••••••••••••                                             │
 └──────────────────────────────────────────────────────────────┘
Password berhasil diganti.
```

Catat password admin di lembar catatan. Perintah `user:password` adalah perintah buatan proyek ini:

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

### H6. Link storage dan cache konfigurasi

🖥️ **VPS (deploy):**

```bash
php artisan storage:link
php artisan optimize
```

Hasil yang diharapkan:

```text
   INFO  The [public/storage] link has been connected to [storage/app/public].

   INFO  Caching framework bootstrap, configuration, and metadata.
  config ........................................................ DONE
  events ........................................................ DONE
  routes ........................................................ DONE
  views ......................................................... DONE
```

💡 `php artisan optimize` membaca `.env` sekali lalu menyimpannya di cache. **Setiap kali `.env` diubah, jalankan ulang
`php artisan optimize`**, kalau tidak nilai baru tidak terbaca.

---

## Bagian I — Build frontend React

🖥️ **VPS (deploy):**

```bash
cd /var/www/tiket-event/frontend
cp .env.example .env
nano .env
```

Isi tiga baris ini (Client Key boleh ada di frontend, Server Key **tidak boleh**):

```env
VITE_API_URL=https://tiket.domainanda.com/api
VITE_MIDTRANS_CLIENT_KEY=SB-Mid-client-xxxxxxxxxxxxxxxx
VITE_MIDTRANS_SNAP_URL=https://app.sandbox.midtrans.com/snap/snap.js
```

Simpan (`Ctrl+O`, `Enter`, `Ctrl+X`), lalu build:

```bash
npm ci
npm run build
```

Hasil yang diharapkan:

```text
added 83 packages, and audited 84 packages in 20s
...
vite v8.3.4 building client environment for production...
dist/index.html                   0.73 kB │ gzip:   0.40 kB
dist/assets/index-B9YGSLEZ.css   46.76 kB │ gzip:   8.38 kB
dist/assets/index-96T3Cnqc.js   784.82 kB │ gzip: 239.71 kB
✓ built in 932ms
```

Peringatan `vulnerability` dari npm atau *Some chunks are larger than 500 kB* bukan error; proses tetap berhasil.

💡 Nilai `VITE_*` **ditanam ke file JavaScript saat build**. Jika `frontend/.env` diubah, jalankan `npm run build` lagi.

---

## Bagian J — Konfigurasi Nginx

### J1. Pasang konfigurasi

File konfigurasi Nginx **dibuat sendiri** di VPS dengan nano. File ini tidak ada di proyek; isinya disalin dari
panduan ini.

🖥️ **VPS (deploy):**

```bash
sudo nano /etc/nginx/sites-available/tiket-event
```

`sudo` wajib karena folder `/etc` milik sistem (masukkan password user `deploy` jika diminta). File ini belum ada, jadi
nano terbuka dengan **layar kosong**. Lalu:

1. Salin **seluruh** isi kotak di bawah, dari baris `# Nginx untuk Tiket Event` sampai tanda `}` paling akhir, lalu
   tempel ke nano (klik kanan atau `Ctrl+V`).
2. Tekan `Ctrl+W`, ketik `server_name`, lalu Enter. Di baris itu, ganti `tiket.domainanda.com` dengan domain Anda
   (mis. `tiket.sekolahku.id`). Titik koma `;` di akhir baris jangan ikut terhapus.
3. Simpan dengan `Ctrl+O`, `Enter`, lalu keluar dengan `Ctrl+X`.

**Isi file `/etc/nginx/sites-available/tiket-event`:**

```nginx
# Nginx untuk Tiket Event: frontend React dan API Laravel dalam SATU domain.
#   https://tiket.domainanda.com/        -> React (frontend/dist)
#   https://tiket.domainanda.com/api/... -> Laravel (backend/public/index.php)
# Karena satu domain, browser tidak perlu izin CORS.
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
- `root` menunjuk ke `frontend/dist`. Folder `backend/` tidak bisa dibuka dari browser, jadi `.env` aman.
- `location /api/` meneruskan semua request API ke `backend/public/index.php` lewat PHP-FPM.
- `location /` dengan `try_files ... /index.html`: path seperti `/my-tickets` bukan file sungguhan, jadi dijawab dengan
  `index.html`, lalu React Router yang menampilkan halamannya. Tanpa ini, refresh halaman = 404.
- `client_max_body_size`: batas bawaan Nginx 1 MB. Tanpa baris ini, upload banner 2 MB ditolak (error 413).

Cek domain di file itu:

```bash
grep server_name /etc/nginx/sites-available/tiket-event
```

Hasil yang diharapkan (domain Anda sendiri):

```text
    server_name tiket.sekolahku.id;
```

Jika masih `tiket.domainanda.com`, domain belum diganti atau file belum disimpan. Buka lagi dengan `sudo nano` lalu
perbaiki. Saat menyimpan muncul `Permission denied`? Anda lupa `sudo`: keluar tanpa menyimpan (`Ctrl+X`, `N`), lalu
ulangi dengan `sudo nano`.

### J2. Aktifkan dan uji

```bash
sudo ln -s /etc/nginx/sites-available/tiket-event /etc/nginx/sites-enabled/
sudo rm /etc/nginx/sites-enabled/default
sudo nginx -t
```

Hasil yang diharapkan:

```text
nginx: the configuration file /etc/nginx/nginx.conf syntax is ok
nginx: configuration file /etc/nginx/nginx.conf test is successful
```

Baru setelah itu muat ulang Nginx:

```bash
sudo systemctl reload nginx
```

Buka `http://tiket.domainanda.com` di browser (masih **http**, belum https). Beranda Tiket Event harus tampil dengan
daftar event. Jika DNS belum aktif, buka `http://IP_VPS`.

> Selalu jalankan `sudo nginx -t` sebelum reload. Konfigurasi yang salah bisa membuat Nginx mati.

Jika `nginx -t` menampilkan error (mis. `unexpected end of file` atau `unknown directive`), biasanya isi file
terpotong atau ada yang terhapus saat menempel. Buka lagi dengan `sudo nano /etc/nginx/sites-available/tiket-event`,
cocokkan dengan kotak di J1, simpan, lalu ulangi `sudo nginx -t`.

---

## Bagian K — Pasang HTTPS gratis

Syarat: DNS sudah aktif ([C7](#c7-cek-apakah-dns-sudah-aktif)) dan port 80 terbuka ([D4](#d4-nyalakan-firewall)).

🖥️ **VPS (deploy):**

```bash
sudo certbot --nginx -d tiket.domainanda.com
```

Certbot akan bertanya tiga hal:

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
| Email | Email Anda (untuk pemberitahuan jika sertifikat hampir habis) |
| Terms of Service | `Y` (wajib) |
| Berbagi email dengan EFF | `N` (bebas) |

Jika berhasil, akhirnya kurang lebih seperti ini:

```text
Successfully received certificate.
...
Deploying certificate
Successfully deployed certificate for tiket.domainanda.com to /etc/nginx/sites-enabled/tiket-event
Congratulations! You have successfully enabled HTTPS on https://tiket.domainanda.com
```

Buka `https://tiket.domainanda.com`: harus ada ikon **gembok**. Membuka `http://` otomatis dialihkan ke `https://`.

Sertifikat berlaku 90 hari dan **diperpanjang otomatis**. Cek perpanjangannya:

```bash
sudo certbot renew --dry-run
```

Hasil yang diharapkan: `Congratulations, all simulated renewals succeeded`.

💡 HTTPS **wajib** untuk aplikasi ini: kamera scanner hanya mau menyala di HTTPS, login dan token terkirim terenkripsi,
dan browser memblokir halaman HTTPS yang memanggil API lewat HTTP.

---

## Bagian L — Queue worker dan scheduler

Sama seperti Nginx, kedua file konfigurasi di bagian ini dibuat sendiri di VPS dengan `sudo nano`. Isinya tidak perlu
diubah sama sekali.

### L1. Queue worker (pengirim email) dengan Supervisor

**Buat file konfigurasi worker** — 🖥️ **VPS (deploy):**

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
tiket-event-worker               RUNNING   pid 12762, uptime 0:00:03
```

Jika `reread` menjawab `No config updates to processes`, file belum tersimpan atau namanya salah. Cek dengan
`ls /etc/supervisor/conf.d/`: harus ada `tiket-event-worker.conf`.

### L2. Scheduler (expire otomatis) dengan cron

**Buat file jadwal cron:**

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

Tunggu 1–2 menit, lalu cek bahwa cron sudah menjalankannya:

```bash
sudo journalctl -u cron -n 5
```

Hasil yang diharapkan: ada baris seperti

```text
CRON[12779]: (www-data) CMD ( cd /var/www/tiket-event/backend && php artisan schedule:run >> /dev/null 2>&1)
```

💡 Supervisor menggantikan terminal `queue:work`, dan cron menggantikan `schedule:work`. Keduanya berjalan sebagai
`www-data` dan otomatis menyala lagi setelah server di-restart.

---

## Bagian M — Uji aplikasi online

### M1. Midtrans

Karena `MIDTRANS_NOTIFICATION_URL` sudah diisi di `.env` (H3), **dashboard Midtrans tidak perlu diubah**. Midtrans
mengirim webhook transaksi yang dibuat dari VPS ke `https://tiket.domainanda.com/api/midtrans/notification`.

### M2. Checklist di browser

1. Buka `https://tiket.domainanda.com`: ada ikon gembok, daftar event tampil.
2. Masuk sebagai `admin@tiket.test` dengan **password baru**. Password lama `password` harus ditolak.
3. Tambah event dengan banner, lalu pastikan banner tampil di beranda.
4. Daftar akun customer, beli tiket, lalu bayar di **Midtrans Payment Simulator**. Status harus berubah sendiri menjadi
   **Pembayaran Berhasil**, dan email masuk ke Mailtrap.
5. Di HP, buka **Scan Check-in** (login admin), lalu scan QR tiket yang tampil di layar laptop.
6. Refresh di halaman `/my-tickets`: tidak boleh 404.

### M3. Smoke test otomatis dari laptop

💻 **Laptop**, folder `frontend`:

```powershell
$env:E2E_BASE_URL = "https://tiket.domainanda.com"
$env:E2E_REMOTE = "1"
$env:E2E_ADMIN_PASSWORD = "password-admin-yang-baru"
npm run test:e2e
```

`E2E_REMOTE=1` melewati langkah yang butuh `php artisan` di laptop. Order pending dari tes ini dibatalkan cron sekitar
35 menit kemudian, sekaligus bukti scheduler berjalan. Tes meninggalkan data uji (akun `e2e-…@tiket.test` dan 2 order).

### M4. Tempat melihat log

| Yang dicek | Perintah (🖥️ VPS, deploy) |
|---|---|
| Error Laravel | `tail -f /var/www/tiket-event/backend/storage/logs/laravel.log` |
| Worker & email | `tail -f /var/www/tiket-event/backend/storage/logs/worker.log` |
| Error Nginx | `sudo tail -f /var/log/nginx/error.log` |
| Request masuk (mis. webhook) | `sudo tail -f /var/log/nginx/access.log` |
| Status layanan | `systemctl status nginx php8.5-fpm mysql` dan `sudo supervisorctl status` |
| Email gagal | `php artisan queue:failed`, kirim ulang dengan `php artisan queue:retry all` |

`tail -f` terus menampilkan baris baru; tekan `Ctrl+C` untuk berhenti.

---

## Bagian N — Perawatan setelah online

### N1. Deploy ulang setelah ada perubahan kode

Alurnya selalu: ubah kode di laptop → commit & push ke GitHub → jalankan skrip `deploy.sh` di VPS. Skrip ini
mengumpulkan semua langkah deploy ulang agar tidak perlu diketik satu per satu.

**Buat skripnya (cukup sekali)** — 🖥️ **VPS (deploy):**

```bash
nano ~/deploy.sh
```

Kali ini **tanpa** `sudo`: skrip disimpan di folder rumah user `deploy` (`/home/deploy`), bukan di dalam folder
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

💡 **Penjelasan:**
- `set -euo pipefail` membuat skrip berhenti pada perintah pertama yang gagal.
- `git pull --ff-only` menolak jika ada file yang diubah langsung di VPS. Aturannya: **jangan edit kode di server**.
- `queue:restart` diperlukan karena worker menyimpan kode lama di memori.
- Skrip disimpan di luar folder proyek, jadi tidak ikut berubah saat `git pull`.

**Setiap ada perubahan kode:** push dari laptop ke GitHub, lalu 🖥️ **VPS (deploy):**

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
...
==> 4/4 Restart queue worker agar memakai kode baru
   INFO  Broadcasting queue restart signal.
Selesai! Aplikasi sudah memakai kode terbaru.
```

### N2. Mengubah `.env`

```bash
nano /var/www/tiket-event/backend/.env      # lalu simpan
cd /var/www/tiket-event/backend
php artisan optimize
php artisan queue:restart
```

Untuk `frontend/.env`: edit, lalu `npm run build` di folder `frontend`.

### N3. Restart layanan

```bash
sudo systemctl restart nginx
sudo systemctl restart php8.5-fpm
sudo supervisorctl restart tiket-event-worker
```

### N4. Backup database

🖥️ **VPS (deploy):**

```bash
mysqldump --no-tablespaces -u tiket -p tiket_event > ~/backup-$(date +%F).sql
ls -lh ~/backup-*.sql
```

Masukkan `PASSWORD_DB`. Opsi `--no-tablespaces` wajib; tanpa itu muncul error `Access denied; you need (at least one of)
the PROCESS privilege(s)`.

Unduh ke laptop — 💻 **Laptop** (ganti tanggalnya):

```powershell
scp deploy@IP_VPS:~/backup-2026-11-16.sql .
```

Memulihkan backup: `mysql -u tiket -p tiket_event < ~/backup-2026-11-16.sql`.

### N5. Menghapus Droplet agar tagihan berhenti

Droplet yang di-**power off** tetap ditagih. Setelah demo selesai dan tidak dipakai lagi:

1. **Droplets** → klik nama Droplet → tab **Settings** → **Destroy** (atau **Actions → Destroy**).
2. Di jendela **Droplet Danger Zone**, pilih tab **Destroy**.
3. Ketik nama Droplet (`tiket-vps`) di kolom konfirmasi, lalu klik **Destroy**.

Semua data di Droplet ikut terhapus, jadi backup database dulu (N4). Hapus juga A record `tiket` di panel DNS (Jalur 1),
atau domainnya di **Networking → Domains** (Jalur 2), agar nama itu tidak mengarah ke IP yang nanti dipakai orang lain.

### N6. Pindah ke Midtrans Production

Hanya setelah akun Midtrans diverifikasi: ganti key ke Production, set `MIDTRANS_IS_PRODUCTION=true` dan
`VITE_MIDTRANS_SNAP_URL=https://app.midtrans.com/snap/snap.js`, lalu jalankan `php artisan optimize` dan `npm run build`.

---

## Bagian O — Masalah umum dan solusinya

| Gejala | Penyebab & solusi |
|---|---|
| `ssh: connect to host ... Connection timed out` | IP salah, Droplet belum siap, atau port 22 tertutup firewall → cek IP; buka Web Console lalu `sudo ufw allow OpenSSH` |
| `Permission denied, please try again.` saat SSH | Password salah. Reset di DigitalOcean: Droplet → **Access** → **Reset Root Password** |
| `WARNING: REMOTE HOST IDENTIFICATION HAS CHANGED!` | Droplet dibuat ulang dengan IP yang sama → 💻 di laptop jalankan `ssh-keygen -R IP_VPS`, lalu SSH lagi |
| `Could not get lock /var/lib/dpkg/lock-frontend` | apt lain sedang berjalan (update otomatis setelah boot) → tunggu 2–5 menit, lalu ulangi |
| `deploy is not in the sudoers file` | Lupa `usermod -aG sudo deploy` → login sebagai root, jalankan, lalu login ulang sebagai deploy |
| `composer install`: `symfony/... requires php >=8.4.1` | PHP masih 8.3 (image Ubuntu 24.04) → buat Droplet dengan Ubuntu 26.04 |
| `composer`/`npm` berhenti dengan `Killed` | RAM habis → tambah swap (D5) |
| `git clone`: `Permission denied (publickey)` | Repo privat tanpa deploy key → G2b |
| GitHub: `Deploy keys are disabled for this repository` | Organisasi mematikan deploy key (bawaan organisasi baru) → owner mengaktifkannya di **Member privileges** (G2b) |
| `SQLSTATE[HY000] [1045] Access denied for user 'tiket'` | `DB_PASSWORD` di `.env` tidak sama dengan password di F2 → perbaiki, lalu `php artisan optimize` |
| `502 Bad Gateway` | PHP-FPM mati → `sudo systemctl restart php8.5-fpm` |
| Error 500, log berisi `Permission denied` di `storage/` | Ulangi kedua perintah `setfacl` (H2) |
| Error 500 tanpa detail | Normal karena `APP_DEBUG=false` → baca `storage/logs/laravel.log` |
| Masih tampil halaman *Welcome to nginx!* | Site `default` belum dihapus atau Nginx belum di-reload (J2) |
| Refresh `/my-tickets` menghasilkan 404 | Baris `try_files $uri $uri/ /index.html` hilang dari config Nginx |
| Upload banner: `413 Request Entity Too Large` | `client_max_body_size` belum ada di config Nginx |
| Banner tidak tampil / URL-nya `localhost` | `APP_URL` salah atau lupa `storage:link` → perbaiki, lalu `php artisan optimize` |
| Frontend masih memanggil `localhost:8000` | `frontend/.env` belum diisi sebelum build → isi, lalu `npm run build` |
| Mengubah `.env` tidak berpengaruh | Config tersimpan di cache → `php artisan optimize` |
| A record sudah dibuat, tetapi `nslookup` tetap `Non-existent domain` lebih dari 1 jam | Record dibuat di panel yang bukan nameserver aktif → cek C3 |
| `nslookup` sudah benar, tetapi browser masih membuka halaman lama/parkir | Cache DNS laptop → `ipconfig /flushdns`, lalu tutup dan buka lagi browser |
| Certbot: `Timeout during connect` / `NXDOMAIN` | DNS belum mengarah ke VPS atau port 80 tertutup → cek C7 dan `sudo ufw status` |
| Certbot gagal padahal `nslookup` menampilkan IP Droplet | Ada record AAAA (IPv6) ke server lain, atau Cloudflare masih *Proxied* → hapus AAAA / pilih DNS only (C4) |
| Kamera scanner tidak mau menyala | Belum HTTPS → Bagian K |
| Sudah bayar tapi status tetap pending | Webhook tidak sampai → cek `MIDTRANS_NOTIFICATION_URL`, lalu `sudo tail /var/log/nginx/access.log` |
| Email tidak terkirim | Worker mati → `sudo supervisorctl status`, lalu baca `worker.log` dan `php artisan queue:failed` |
| Order pending tidak pernah kedaluwarsa | cron tidak berjalan → cek `/etc/cron.d/tiket-event` dan `sudo journalctl -u cron -n 5` |
| `journalctl` menulis *You are currently not seeing messages from other users* | Kurang `sudo` → `sudo journalctl -u cron -n 5` |
| nano: `[ Error writing ... Permission denied ]` | File di `/etc` dibuka tanpa `sudo` → keluar tanpa menyimpan (`Ctrl+X`, `N`), ulangi dengan `sudo nano` |
| `sudo nginx -t`: `unexpected end of file` / `unknown directive` | Isi config terpotong saat ditempel → `sudo nano /etc/nginx/sites-available/tiket-event`, cocokkan dengan J1 |
| `bash: /home/deploy/deploy.sh: No such file or directory` | Skrip deploy belum dibuat → buat dulu (N1) |
| `deploy.sh`: `$'\r': command not found` | Skrip dibuat di Windows lalu diunggah (line ending CRLF) → buat ulang langsung di VPS dengan `nano ~/deploy.sh` (N1) |
| `git pull` gagal (`Not possible to fast-forward`) | Ada file yang diedit langsung di VPS → `git status`, kembalikan dengan `git checkout -- <file>` |

---

## 🧑‍🏫 Catatan Mengajar (deploy)

- **Sehari sebelumnya:** buat Droplet dan atur DNS (Bagian C, karena DNS butuh waktu), lalu kerjakan Bagian D–E
  (update dan pasang software, ±15 menit), agar waktu kelas fokus ke Bagian F–M (±60 menit termasuk penjelasan).
- Jika DNS ternyata belum aktif saat kelas, pakai alamat `sslip.io` (C6) agar demo tetap berjalan. Domain asli bisa
  dipasang belakangan dengan langkah "Mengganti domain di kemudian hari" di C6.
- Tunjukkan `nslookup` di depan kelas (C3 dan C7). Siswa melihat langsung bahwa DNS hanya menerjemahkan nama menjadi IP.
- Mulai demo dengan tabel "laptop vs VPS" di 0.1. Siswa lebih mudah mengikuti jika tahu setiap langkah menggantikan apa.
- Tampilkan lembar catatan (0.4) di layar dan isi bersama, agar siswa terbiasa mencatat IP, password, dan key dengan rapi.
- Di Bagian J, L, dan N siswa membuat file konfigurasi server sendiri dengan nano. Kesalahan yang paling sering: lupa
  `sudo`, atau isi terpotong saat ditempel. `sudo nginx -t` dan `sudo supervisorctl status` langsung menunjukkannya.
- Momen yang paling berkesan untuk ditunjukkan: refresh `/my-tickets` sebelum dan sesudah `try_files`; gembok HTTPS
  setelah Certbot; scan QR memakai kamera HP; lalu smoke test Playwright yang berjalan terhadap domain asli.
- Setelah demo, data uji bisa dibersihkan dengan `php artisan migrate:fresh --seed --force`, lalu ganti lagi password
  akun demo dengan `user:password`. Jika Droplet tidak dipakai lagi, **Destroy** (N5) agar tagihan berhenti.

---

⬅️ [P10 — Pengujian, Bug Fix & Deploy](P10-pengujian-bugfix-deploy.md) · 🏠 [Daftar isi](../../README.md#daftar-isi) · [P10 (lanjutan) — Panduan Deploy ke VPS Sumopod](P10c-deploy-sumopod.md) ➡️
