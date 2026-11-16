<?php

/*
 * SIMULASI WAR TICKET
 * ===================
 * Ratusan ribu pembeli menyerbu POST /api/checkout bersamaan, lalu Midtrans
 * "membanjiri" webhook dengan notifikasi ganda. Di akhir, isi database diperiksa:
 * tidak boleh ada overselling, tiket dobel, email dobel, atau kuota bocor.
 *
 * Jalankan dari folder backend:
 *   php tools/war-ticket/run.php                       (1 juta tiket, 600 ribu pembeli)
 *   php tools/war-ticket/run.php --tickets=10000       (uji cepat)
 *   php tools/war-ticket/run.php --tickets=10000 --naive   (pembanding tanpa lockForUpdate)
 *
 * Opsi:
 *   --tickets=N      total stok tiket (dibagi VIP 10%, Festival 30%, Tribun 60%)  [1000000]
 *   --buyers=N       jumlah pembeli                                     [60% dari tickets]
 *   --workers=N      proses PHP paralel (= request yang diproses bersamaan)           [50]
 *
 * Perkiraan durasi di laptop (Laragon, MySQL bawaan): ~270 checkout/detik dan ~700
 * webhook/detik, jadi 1 juta tiket butuh sekitar 1 jam dan database ±1,5 GB.
 * Coba dulu --tickets=100000 (±6 menit).
 *   --midtrans=A-B   latensi palsu API Midtrans dalam ms, mis. 150-400              [0]
 *   --pay=P          persen order yang dibayar, sisanya expire                       [70]
 *   --dup=D          tiap notifikasi webhook dikirim D kali bersamaan                 [2]
 *   --naive          pakai checkout TANPA lockForUpdate (untuk melihat overselling)
 *   --skip-webhook   hanya fase checkout
 *
 * Semua data ditulis ke database terpisah "tiket_event_war" (dibuat ulang setiap run).
 * Midtrans dan email dipalsukan: tidak ada request ke Midtrans maupun Mailtrap.
 */

ini_set('memory_limit', '4G');
require __DIR__.'/lib.php';

use App\Models\Event;
use App\Models\TicketType;
use App\Models\User;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

$opt = getopt('', ['tickets:', 'buyers:', 'workers:', 'midtrans:', 'pay:', 'dup:', 'naive', 'skip-webhook']);
$tickets = (int) ($opt['tickets'] ?? 1000000);
$buyers = (int) ($opt['buyers'] ?? round($tickets * 0.6));
$workers = (int) ($opt['workers'] ?? 50);
$range = array_map('intval', explode('-', (string) ($opt['midtrans'] ?? '0')));
$midtrans = [$range[0], $range[1] ?? $range[0]];
$payRate = (int) ($opt['pay'] ?? 70);
$dup = max(1, (int) ($opt['dup'] ?? 2));
$naive = isset($opt['naive']);
$withWebhook = ! $naive && ! isset($opt['skip-webhook']);

function line(string $s = ''): void
{
    echo $s, PHP_EOL;
}

$app = war_boot();

// ------------------------------------------------------------------ cek & siapkan database
$c = config('database.connections.mysql');
$pdo = new PDO("mysql:host={$c['host']};port={$c['port']}", $c['username'], $c['password']);
$pdo->exec('CREATE DATABASE IF NOT EXISTS `'.WAR_DB.'` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');

$maxConn = (int) $pdo->query('SELECT @@max_connections')->fetchColumn();
$used = (int) $pdo->query("SHOW STATUS LIKE 'Threads_connected'")->fetch()[1];
if ($workers + 10 > $maxConn - $used) { // +1 penyerang di fase webhook, +1 run.php
    exit("STOP: --workers=$workers terlalu banyak. MySQL max_connections=$maxConn, sedang dipakai $used.\n");
}

$runDir = WAR_RUNS.'/'.date('Ymd-His').($naive ? '-naive' : '');
@mkdir($runDir, 0777, true);

// Ctrl+C: minta semua worker berhenti dengan rapi
if (function_exists('sapi_windows_set_ctrl_handler')) {
    sapi_windows_set_ctrl_handler(function () use ($runDir) {
        foreach (glob("$runDir/*", GLOB_ONLYDIR) as $d) {
            touch("$d/stop");
        }
        exit("\nDihentikan. Worker diminta berhenti.\n");
    });
}

line('=== SIMULASI WAR TICKET'.($naive ? ' (MODE NAIVE: TANPA lockForUpdate)' : '').' ===');
$t0 = microtime(true);

// Pengaman ganda sebelum menghapus semua tabel
if (DB::connection()->getDatabaseName() !== WAR_DB) {
    exit("STOP: bukan database simulasi\n");
}
// Hanya boleh satu simulasi dalam satu waktu: dua run di database yang sama saling
// menghapus data (TRUNCATE/DROP di tengah war = order_items hilang, kuota "bocor").
// Kunci ini dilepas otomatis oleh MySQL saat run.php selesai.
if (! DB::selectOne("SELECT GET_LOCK('war-ticket-simulation', 0) AS ok")->ok) {
    exit('STOP: simulasi lain sedang berjalan di database '.WAR_DB."\n");
}
Artisan::call('migrate:fresh', ['--force' => true]);
war_disable_binlog();

$event = Event::create([
    'title' => 'Konser War Ticket 2026', 'slug' => 'konser-war-ticket-2026', 'description' => 'Simulasi war ticket',
    'venue' => 'Stadion Utama', 'start_at' => now()->addMonths(3), 'status' => 'published',
]);

$typeIds = [];
$quota = [];
$left = $tickets;
foreach (WAR_TYPES as $k => $t) {
    $q = $k === array_key_last(WAR_TYPES) ? $left : (int) round($tickets * $t['share']);
    $left -= $q;
    $type = TicketType::create(['event_id' => $event->id, 'name' => $t['name'], 'price' => $t['price'], 'quota' => $q]);
    $typeIds[] = $type->id;
    $quota[$type->id] = $q;
}
$names = TicketType::pluck('name', 'id')->all();

// Pembeli + token login Sanctum dibuat massal dengan SQL (jauh lebih cepat dari Eloquent)
$password = Hash::make('password');
DB::statement('SET SESSION cte_max_recursion_depth = 200000');
for ($from = 1; $from <= $buyers; $from += 100000) {
    $to = min($buyers, $from + 99999);
    $seq = 'WITH RECURSIVE seq (n) AS (SELECT ? UNION ALL SELECT n + 1 FROM seq WHERE n < ?)';
    DB::insert("INSERT INTO users (id, name, email, password, role, created_at, updated_at) $seq
        SELECT n, CONCAT('Pembeli ', n), CONCAT('pembeli', n, '@war.test'), ?, 'customer', NOW(), NOW() FROM seq",
        [$from, $to, $password]);
    DB::insert("INSERT INTO personal_access_tokens (id, tokenable_type, tokenable_id, name, token, abilities, created_at, updated_at) $seq
        SELECT n, ?, n, 'war', SHA2(CONCAT('war-', n), 256), '[\"*\"]', NOW(), NOW() FROM seq",
        [$from, $to, User::class]);
}

$demand = array_fill_keys($typeIds, 0);
for ($i = 1; $i <= $buyers; $i++) {
    foreach (war_cart($i, $typeIds) as $it) {
        $demand[$it['ticket_type_id']] += $it['qty'];
    }
}

line(sprintf('Stok      : %s tiket (%s)', war_n($tickets),
    implode(', ', array_map(fn ($id) => $names[$id].' '.war_n($quota[$id]), $typeIds))));
line(sprintf('Pembeli   : %s orang, meminta %s tiket (%.1fx stok)', war_n($buyers), war_n(array_sum($demand)), array_sum($demand) / $tickets));
line(sprintf('Server    : %d worker PHP paralel, Midtrans palsu %s', $workers,
    $midtrans[1] > 0 ? "{$midtrans[0]}-{$midtrans[1]} ms" : 'tanpa latensi'));
line(sprintf('Persiapan data selesai dalam %s', war_dur(microtime(true) - $t0)));

// ------------------------------------------------------------------ helpers
function pct(array $sorted, float $p): float
{
    return $sorted ? $sorted[(int) floor(($p / 100) * (count($sorted) - 1))] : 0;
}

/**
 * Jalankan satu gelombang: spawn worker, tunggu semua di garis start, GO,
 * tampilkan progres, lalu gabungkan hasil semua worker.
 */
function war_wave(string $dir, array $cfg, int $n, int $total, callable $status): array
{
    foreach (['ready', 'out', 'progress'] as $d) {
        @mkdir("$dir/$d", 0777, true);
    }
    file_put_contents("$dir/config.json", json_encode($cfg));

    $t0 = microtime(true);
    $procs = [];
    for ($w = 0; $w < $n; $w++) {
        $procs[$w] = proc_open(
            [PHP_BINARY, __DIR__.'/worker.php', $dir, (string) $w],
            [1 => ['file', "$dir/out/$w.log", 'w'], 2 => ['file', "$dir/out/$w.err", 'w']],
            $pipes
        );
    }

    while (count(glob("$dir/ready/*")) < $n) {
        foreach ($procs as $w => $p) {
            if (! proc_get_status($p)['running'] && ! is_file("$dir/ready/$w")) {
                exit("Worker $w berhenti sebelum start:\n".file_get_contents("$dir/out/$w.log").file_get_contents("$dir/out/$w.err"));
            }
        }
        usleep(100000);
    }
    line(sprintf('  %d worker siap (boot %s). GO!', $n, war_dur(microtime(true) - $t0)));

    $goAt = microtime(true) + 1.0;
    file_put_contents("$dir/go.tmp", sprintf('%.6f', $goAt));
    rename("$dir/go.tmp", "$dir/go");

    // Progres tiap 5 detik
    $lastPrint = $goAt;
    $lastDone = 0;
    while (array_filter($procs, fn ($p) => proc_get_status($p)['running'])) {
        usleep(250000);
        $now = microtime(true);
        $status($now - $goAt); // dipanggil sering, untuk mencatat kapan stok habis
        if ($now - $lastPrint >= 5) {
            $done = array_sum(array_map(fn ($f) => (int) @file_get_contents($f), glob("$dir/progress/*")));
            $rate = ($done - $lastDone) / ($now - $lastPrint);
            $eta = $rate > 0 ? war_dur(($total - $done) / $rate) : '-';
            line(sprintf('  [%7s] %5.1f%%  %s/%s request | %s req/s | sisa ~%s | %s',
                war_dur($now - $goAt), 100 * $done / max(1, $total), war_n($done), war_n($total),
                war_n($rate), $eta, $status($now - $goAt)));
            [$lastPrint, $lastDone] = [$now, $done];
        }
    }
    foreach ($procs as $p) {
        proc_close($p);
    }

    $agg = ['count' => [], 'lat' => [], 'rejected' => [], 'errors' => [], 'forged' => [], 'end' => 0, 'mem' => 0, 'go' => $goAt];
    for ($w = 0; $w < $n; $w++) {
        $r = json_decode((string) @file_get_contents("$dir/out/$w.json"), true);
        if (! $r) {
            exit("Worker $w tidak menulis hasil:\n".file_get_contents("$dir/out/$w.log").file_get_contents("$dir/out/$w.err"));
        }
        foreach ($r['count'] as $code => $k) {
            $agg[$r['attacker'] ? 'forged' : 'count'][$code] = ($agg[$r['attacker'] ? 'forged' : 'count'][$code] ?? 0) + $k;
        }
        foreach ($r['errors'] as $msg => $k) {
            $agg['errors'][$msg] = ($agg['errors'][$msg] ?? 0) + $k;
        }
        array_push($agg['lat'], ...$r['lat']);
        array_push($agg['rejected'], ...$r['rejected']);
        $agg['end'] = max($agg['end'], $r['end']);
        $agg['mem'] = max($agg['mem'], $r['mem_mb']);
    }
    sort($agg['lat']);
    ksort($agg['count']);

    $dur = $agg['end'] - $goAt;
    $all = array_sum($agg['count']) + array_sum($agg['forged']);
    line(sprintf('  Selesai dalam %s, rata-rata %s request/detik', war_dur($dur), war_n($all / max($dur, 0.001))));
    line(sprintf('  Latensi: p50 %s ms | p95 %s ms | p99 %s ms | max %s ms',
        war_n(pct($agg['lat'], 50)), war_n(pct($agg['lat'], 95)), war_n(pct($agg['lat'], 99)), war_n(end($agg['lat']) ?: 0)));

    return $agg;
}

function stock_report(): array
{
    return DB::select("
        SELECT tt.id, tt.name, tt.quota, tt.sold,
          COALESCE(SUM(CASE WHEN o.status IN ('pending','paid') THEN oi.qty END), 0) AS reserved,
          COALESCE(SUM(CASE WHEN o.status = 'paid' THEN oi.qty END), 0) AS paid_qty
        FROM ticket_types tt
        LEFT JOIN order_items oi ON oi.ticket_type_id = tt.id
        LEFT JOIN orders o ON o.id = oi.order_id
        GROUP BY tt.id, tt.name, tt.quota, tt.sold ORDER BY tt.id");
}

$checks = [];
$summary = ['options' => compact('tickets', 'buyers', 'workers', 'midtrans', 'payRate', 'dup', 'naive')];

// ================================================================== FASE 1: WAR CHECKOUT
line();
line('--- Fase 1: war checkout (POST /api/checkout) ---');
$soldOutAt = [];
$cfg = ['phase' => 'checkout', 'buyers' => $buyers, 'workers' => $workers, 'type_ids' => $typeIds, 'midtrans' => $midtrans, 'naive' => $naive];
$r1 = war_wave("$runDir/1-checkout", $cfg, $workers, $buyers, function (float $t) use (&$soldOutAt, $quota) {
    $sold = DB::table('ticket_types')->pluck('sold', 'id');
    foreach ($sold as $id => $s) {
        if ($s >= $quota[$id] && ! isset($soldOutAt[$id])) {
            $soldOutAt[$id] = $t;
        }
    }

    return 'terjual '.war_n($sold->sum()).' tiket';
});

foreach ($r1['count'] as $code => $k) {
    $label = [201 => 'checkout berhasil', 422 => 'ditolak (kuota habis)'][$code] ?? 'TIDAK TERDUGA';
    line(sprintf('  HTTP %d %-22s: %s', $code, $label, war_n($k)));
}
foreach (array_slice($r1['errors'], 0, 5, true) as $msg => $k) {
    line("      {$k}x $msg");
}

$stock = stock_report();
line();
line('  Stok setelah war:');
$oversold = 0;
$remaining = [];
foreach ($stock as $s) {
    $over = $s->reserved - $s->quota;
    $oversold += max(0, $over);
    $remaining[$s->id] = $s->quota - $s->reserved;
    line(sprintf('    %-8s kuota %9s | dipesan %9s | %s', $s->name, war_n($s->quota), war_n($s->reserved),
        $over > 0 ? 'OVERSOLD +'.war_n($over).' !!!'
            : ($over === 0 ? 'HABIS'.(isset($soldOutAt[$s->id]) ? ' dalam ~'.war_dur($soldOutAt[$s->id]) : '') : 'sisa '.war_n(-$over))));
}

// Pembeli yang ditolak padahal stok akhirnya masih cukup = tanda ada bug
$falseReject = 0;
foreach ($r1['rejected'] as $i) {
    $fits = true;
    foreach (war_cart($i, $typeIds) as $it) {
        $fits = $fits && $remaining[$it['ticket_type_id']] >= $it['qty'];
    }
    $falseReject += (int) $fits;
}

$pendingOrders = DB::table('orders')->where('status', 'pending')->count();
$checks += [
    'Tidak ada overselling (tiket dipesan <= kuota)' => $oversold === 0,
    'Kolom sold = jumlah tiket di order (kuota tidak bocor)' => collect($stock)->every(fn ($s) => (int) $s->sold === (int) $s->reserved),
    'Jumlah order = jumlah respons 201' => $pendingOrders === ($r1['count'][201] ?? 0),
    'Tidak ada respons selain 201/422 (error 500, deadlock, timeout)' => array_diff(array_keys($r1['count']), [201, 422]) === [],
    'Tidak ada pembeli ditolak padahal stok cukup' => $falseReject === 0,
];
$summary['checkout'] = ['count' => $r1['count'], 'oversold' => $oversold, 'sold_out_at' => $soldOutAt, 'errors' => $r1['errors']];

// ================================================================== FASE 2: BADAI WEBHOOK
if ($withWebhook && $pendingOrders > 0) {
    line();
    line('--- Fase 2: badai webhook Midtrans (POST /api/midtrans/notification) ---');

    $ids = DB::table('orders')->where('status', 'pending')->orderBy('id')->pluck('id');
    $willPay = $ids->filter(fn ($id) => war_will_pay($id, $payRate));
    $victims = $ids->reject(fn ($id) => war_will_pay($id, $payRate))->take(5)->values()->all();
    $perGroup = max(1, intdiv($workers, $dup));
    $n = $perGroup * $dup + 1; // + 1 worker penyerang

    line(sprintf('  %s order: %s dibayar (settlement), %s tidak dibayar (expire)',
        war_n($ids->count()), war_n($willPay->count()), war_n($ids->count() - $willPay->count())));
    line(sprintf('  Tiap notifikasi dikirim %dx oleh worker berbeda + %d notifikasi palsu (signature salah)', $dup, count($victims)));

    $cfg = ['phase' => 'webhook', 'per_group' => $perGroup, 'attacker' => $n - 1, 'victims' => $victims,
        'pay' => $payRate, 'midtrans' => [0, 0], 'naive' => false];
    $r2 = war_wave("$runDir/2-webhook", $cfg, $n, $ids->count() * $dup + count($victims), function () {
        static $last = 0, $text = '';
        if (microtime(true) - $last > 4) { // query ringan, cukup tiap beberapa detik
            $text = 'tiket terbit '.war_n(DB::table('tickets')->count());
            $last = microtime(true);
        }

        return $text;
    });

    foreach ($r2['count'] as $code => $k) {
        line(sprintf('  HTTP %d : %s', $code, war_n($k)));
    }
    foreach ($r2['forged'] as $code => $k) {
        line(sprintf('  HTTP %d : %s (notifikasi palsu)', $code, war_n($k)));
    }
    foreach (array_slice($r2['errors'], 0, 5, true) as $msg => $k) {
        line("      {$k}x $msg");
    }

    $status = DB::table('orders')->selectRaw('status, COUNT(*) n')->groupBy('status')->pluck('n', 'status')->all();
    $badTickets = DB::selectOne("
        SELECT COUNT(*) n FROM (
          SELECT oi.id FROM order_items oi
          JOIN orders o ON o.id = oi.order_id AND o.status = 'paid'
          LEFT JOIN tickets t ON t.order_item_id = oi.id
          GROUP BY oi.id, oi.qty HAVING COUNT(t.id) <> oi.qty) x")->n;
    $ticketsOnUnpaid = DB::table('tickets')->join('order_items', 'order_items.id', '=', 'tickets.order_item_id')
        ->join('orders', 'orders.id', '=', 'order_items.order_id')->where('orders.status', '!=', 'paid')->count();
    $mailPaid = DB::table('jobs')->where('payload', 'like', '%PaymentSuccessMail%')->count();
    $mailExpired = DB::table('jobs')->where('payload', 'like', '%OrderExpiredMail%')->count();
    $stock = stock_report();

    line();
    line(sprintf('  Order lunas %s | expired %s | masih pending %s',
        war_n($status['paid'] ?? 0), war_n($status['expired'] ?? 0), war_n($status['pending'] ?? 0)));
    line(sprintf('  Tiket terbit %s | email mengantre: berhasil %s, kedaluwarsa %s',
        war_n(DB::table('tickets')->count()), war_n($mailPaid), war_n($mailExpired)));
    line('  Stok setelah webhook:');
    foreach ($stock as $s) {
        line(sprintf('    %-8s kuota %9s | lunas %9s | kembali ke stok %9s',
            $s->name, war_n($s->quota), war_n($s->paid_qty), war_n($s->quota - $s->sold)));
    }

    $checks += [
        'Webhook: status order sesuai rencana, tidak ada yang tertinggal pending' => ($status['paid'] ?? 0) === $willPay->count()
            && ($status['expired'] ?? 0) === $ids->count() - $willPay->count() && ! isset($status['pending']),
        "Webhook: tiket terbit tepat sekali walau notifikasi dikirim {$dup}x" => (int) $badTickets === 0,
        'Webhook: order expired tidak punya tiket' => $ticketsOnUnpaid === 0,
        'Webhook: email "berhasil" tepat 1x per order lunas' => $mailPaid === ($status['paid'] ?? 0),
        'Webhook: email "kedaluwarsa" tepat 1x per order expired' => $mailExpired === ($status['expired'] ?? 0),
        'Webhook: kuota order expired kembali ke stok (sold = tiket lunas)' => collect($stock)->every(fn ($s) => (int) $s->sold === (int) $s->paid_qty),
        'Webhook: semua notifikasi palsu ditolak 403' => ($r2['forged'][403] ?? 0) === count($victims),
        'Webhook: tidak ada respons selain 200/403' => array_diff(array_keys($r2['count']), [200]) === [],
    ];
    $summary['webhook'] = ['count' => $r2['count'], 'forged' => $r2['forged'], 'status' => $status, 'errors' => $r2['errors']];
}

// ================================================================== HASIL
$size = DB::selectOne('SELECT ROUND(SUM(data_length + index_length) / 1048576) mb FROM information_schema.tables WHERE table_schema = ?', [WAR_DB])->mb;

line();
line('=== HASIL PEMERIKSAAN ===');
foreach ($checks as $label => $ok) {
    line(($ok ? '  [LULUS] ' : '  [GAGAL] ').$label);
}
line(sprintf('Total waktu %s. Database %s sekarang %s MB. Log: %s',
    war_dur(microtime(true) - $t0), WAR_DB, war_n($size), $runDir));

$summary['checks'] = $checks;
file_put_contents("$runDir/summary.json", json_encode($summary, JSON_PRETTY_PRINT));
exit(in_array(false, $checks, true) ? 1 : 0);
