<?php

/*
 * Simulasi WAR TICKET: kode bersama untuk run.php dan worker.php.
 *
 * Memakai kode backend proyek ini APA ADANYA (route, Sanctum, Form Request,
 * OrderService, webhook), tetapi dengan DATABASE TERPISAH (tiket_event_war)
 * supaya data development di database utama tidak tersentuh.
 */

const WAR_DB = 'tiket_event_war';
define('BACKEND', dirname(__DIR__, 2));
define('WAR_RUNS', __DIR__.'/runs');

// Ditimpa SEBELUM Laravel membaca .env (nilai yang sudah ada tidak ditimpa .env)
foreach ([
    'DB_DATABASE' => WAR_DB,
    'MAIL_MAILER' => 'log',           // pengaman: tidak ada email ke Mailtrap
    'QUEUE_CONNECTION' => 'database', // job email cukup mengantre di DB simulasi
] as $k => $v) {
    putenv("$k=$v");
    $_ENV[$k] = $v;
    $_SERVER[$k] = $v;
}

require BACKEND.'/vendor/autoload.php';

use App\Models\Order;
use App\Models\TicketType;
use App\Models\User;
use App\Services\MidtransService;
use App\Services\OrderService;
use Illuminate\Contracts\Http\Kernel as HttpKernel;
use Illuminate\Foundation\Application;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

// Jenis tiket. share = porsi dari total stok, minat = peluang dipilih pembeli (%)
const WAR_TYPES = [
    ['name' => 'VIP', 'price' => 1500000, 'share' => 0.10, 'minat' => 15],
    ['name' => 'Festival', 'price' => 750000, 'share' => 0.30, 'minat' => 30],
    ['name' => 'Tribun', 'price' => 350000, 'share' => 0.60, 'minat' => 55],
];

function war_boot(): Application
{
    $app = require BACKEND.'/bootstrap/app.php';
    $app->make(HttpKernel::class)->bootstrap();

    $db = config('database.connections.'.config('database.default').'.database');
    if ($db !== WAR_DB) {
        fwrite(STDERR, "STOP: koneksi mengarah ke '$db', bukan database simulasi\n");
        exit(1);
    }

    // Log simulasi dipisah dari storage/logs/laravel.log milik proyek
    config([
        'logging.channels.war' => ['driver' => 'single', 'path' => WAR_RUNS.'/laravel-war.log'],
        'logging.default' => 'war',
    ]);

    return $app;
}

// Matikan binary log untuk koneksi ini saja (data simulasi tidak perlu direplikasi,
// dan binlog jutaan baris bisa memakan beberapa GB disk).
function war_disable_binlog(): void
{
    try {
        DB::statement('SET SESSION sql_log_bin = 0');
    } catch (Throwable) {
        // tidak punya hak akses: biarkan binlog tetap jalan
    }
}

// Keranjang pembeli ke-$i: acak tapi deterministik, sehingga worker dan run.php
// menghasilkan keranjang yang sama tanpa perlu saling mengirim data.
function war_cart(int $i, array $typeIds): array
{
    mt_srand(crc32("keranjang-$i"));
    $pick = function (): int {
        $r = mt_rand(1, 100);
        $acc = 0;
        foreach (WAR_TYPES as $k => $t) {
            $acc += $t['minat'];
            if ($r <= $acc) {
                return $k;
            }
        }

        return array_key_last(WAR_TYPES);
    };

    $a = $pick();
    if (mt_rand(1, 100) <= 50) {
        return [['ticket_type_id' => $typeIds[$a], 'qty' => mt_rand(1, 4)]];
    }

    // Separuh pembeli membeli 2 jenis sekaligus, urutannya acak
    // (menguji sortBy di OrderService yang mencegah deadlock)
    do {
        $b = $pick();
    } while ($b === $a);

    return [
        ['ticket_type_id' => $typeIds[$a], 'qty' => mt_rand(1, 2)],
        ['ticket_type_id' => $typeIds[$b], 'qty' => mt_rand(1, 2)],
    ];
}

// Token Sanctum pembeli ke-$i (dibuat massal oleh run.php: id = $i, token = sha256("war-$i"))
function war_token(int $i): string
{
    return "$i|war-$i";
}

// Apakah order ini akan dibayar? (deterministik per order)
function war_will_pay(int $orderId, int $payRate): bool
{
    return crc32("bayar-$orderId") % 100 < $payRate;
}

// Notifikasi Midtrans tiruan, dengan signature_key yang benar untuk $serverKey
function war_notification(object $order, string $status, string $serverKey): array
{
    $code = $status === 'settlement' ? '200' : '407';
    $gross = $order->total.'.00'; // Midtrans mengirim gross_amount sebagai string

    return [
        'order_id' => $order->order_code,
        'status_code' => $code,
        'gross_amount' => $gross,
        'transaction_status' => $status,
        'fraud_status' => 'accept',
        'payment_type' => 'bank_transfer',
        'transaction_id' => 'trx-'.md5($order->order_code),
        'signature_key' => hash('sha512', $order->order_code.$code.$gross.$serverKey),
    ];
}

function war_n(int|float $n): string
{
    return number_format($n, 0, ',', '.');
}

function war_dur(float $s): string
{
    return $s >= 60 ? sprintf('%dm %02ds', intdiv((int) $s, 60), (int) $s % 60) : sprintf('%.1f s', $s);
}

// Midtrans palsu: tidak ada request ke sandbox, hanya meniru latensi API-nya.
class FakeMidtransService extends MidtransService
{
    public function __construct(private int $minMs = 0, private int $maxMs = 0)
    {
        parent::__construct();
    }

    public function createSnapToken(Order $order): string
    {
        if ($this->maxMs > 0) {
            usleep(random_int($this->minMs, $this->maxMs) * 1000);
        }

        return 'FAKE-SNAP-'.$order->order_code;
    }
}

// Pembanding (--naive): checkout PERSIS seperti OrderService::checkout, hanya tanpa lockForUpdate().
class NaiveOrderService extends OrderService
{
    public function checkout(User $user, array $items): Order
    {
        $order = DB::transaction(function () use ($user, $items) {
            $total = 0;
            $lines = [];

            foreach (collect($items)->sortBy('ticket_type_id') as $item) {
                $ticketType = TicketType::with('event')
                    // ->lockForUpdate()   <-- satu-satunya perbedaan
                    ->findOrFail($item['ticket_type_id']);

                if ($ticketType->event->status !== 'published') {
                    throw ValidationException::withMessages(['items' => 'belum dijual']);
                }

                if ($ticketType->remaining() < $item['qty']) {
                    throw ValidationException::withMessages([
                        'items' => "Sisa kuota tiket {$ticketType->name} tinggal {$ticketType->remaining()}.",
                    ]);
                }

                $ticketType->increment('sold', $item['qty']);

                $lines[] = ['ticket_type_id' => $ticketType->id, 'qty' => $item['qty'], 'price' => $ticketType->price];
                $total += $ticketType->price * $item['qty'];
            }

            $order = $user->orders()->create([
                'order_code' => 'INV-'.now()->format('Ymd').'-'.Str::upper(Str::random(6)),
                'total' => $total,
                'status' => 'pending',
                'expires_at' => now()->addMinutes(config('midtrans.expiry_minutes')),
            ]);
            $order->items()->createMany($lines);

            return $order;
        });

        $order->update(['snap_token' => app(MidtransService::class)->createSnapToken($order)]);

        return $order;
    }
}
