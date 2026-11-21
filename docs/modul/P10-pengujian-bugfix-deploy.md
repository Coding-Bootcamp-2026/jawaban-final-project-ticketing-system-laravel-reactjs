# P10 — Pengujian, Bug Fix & Deploy

## 10.1 Skenario uji end-to-end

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

## 10.2 Smoke test otomatis dengan Playwright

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
| `E2E_REMOTE=1` | Menguji server hasil deploy: langkah yang butuh `php artisan` lokal dilewati ([panduan deploy, M3](P10b-deploy-vps.md#m3-smoke-test-otomatis-dari-laptop)) |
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

## 🧑‍🏫 Catatan Mengajar 10.2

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

## 10.3 Bug yang sering ditemui siswa

| Gejala | Penyebab & solusi |
|---|---|
| `SQLSTATE[HY000] [2002]` | MySQL belum jalan → Laragon **Start All** |
| `Route [login] not defined` | Header `Accept: application/json` tidak dikirim / lupa `redirectGuestsTo` |
| Error CORS di browser | Laravel mati atau `VITE_API_URL` salah. Di produksi, frontend & API satu domain ([panduan deploy](P10b-deploy-vps.md)) sehingga CORS tidak diperlukan |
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

## 10.4 Build frontend

```bash
cd frontend
npm run lint
npm run build      # hasil di folder dist/
npm run preview    # mencoba hasil build secara lokal
```

> Peringatan *"Some chunks are larger than 500 kB"* bukan error. Itu karena library scanner cukup besar.
> Sebagai latihan lanjutan, halaman Scanner bisa di-*lazy load* dengan `React.lazy()`.

## 10.5 Deploy ke VPS

Panduan deploy ada di file tersendiri, ditulis langkah demi langkah untuk pemula. Pilih sesuai penyedia VPS:

👉 **[P10 (lanjutan) — Panduan Deploy ke VPS Sumopod](P10c-deploy-sumopod.md)**: penyedia lokal, bayar dengan rupiah,
VPS dan domain dibeli di satu dashboard. Sudah dipraktikkan sampai pembayaran Midtrans berhasil.

👉 **[P10 (lanjutan) — Panduan Deploy ke VPS DigitalOcean](P10b-deploy-vps.md)**: bayar dengan kartu kredit/PayPal,
domain dibeli di tempat lain.

Isi kedua panduan: istilah penting, lembar catatan, membuat Droplet, mengarahkan domain, SSH pertama kali, firewall, pemasangan
software, database, deploy key untuk repo privat, `.env` produksi, Nginx, HTTPS, Supervisor dan cron, uji akhir,
perawatan (deploy ulang, backup, biaya), serta tabel masalah umum. Setiap langkah dilengkapi contoh hasil yang
seharusnya muncul.

## 🧑‍🏫 Catatan Mengajar P10

- Minta siswa saling menguji aplikasi teman (*peer testing*) memakai checklist 10.1 dan mencatat bug di GitHub Issues.
- Jalankan `npm run test:e2e` di depan kelas sebagai penutup: semua skenario berjalan sendiri dalam ±5 menit.
- Ingatkan agar `.env` tidak ikut ter-push: cek dengan `git status` sebelum commit.
- Persiapan dan alur demo deploy ada di [Catatan Mengajar panduan deploy](P10b-deploy-vps.md#-catatan-mengajar-deploy).

---

⬅️ [P9 — Scanner Check-in, Transaksi & Dashboard](P09-scanner-transaksi-dashboard.md) · 🏠 [Daftar isi](../../README.md#daftar-isi) · [P10 (lanjutan) — Panduan Deploy ke VPS DigitalOcean](P10b-deploy-vps.md) ➡️
