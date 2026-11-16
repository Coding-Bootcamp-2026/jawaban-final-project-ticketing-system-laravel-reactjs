<?php

/*
 * Satu worker = satu proses PHP yang melayani banyak request secara bergiliran,
 * seperti satu proses PHP-FPM di server sungguhan. Dijalankan oleh run.php:
 *   php worker.php <runDir> <nomor_worker>
 */
ini_set('memory_limit', '1G');
require __DIR__.'/lib.php';

use App\Services\MidtransService;
use App\Services\OrderService;
use Illuminate\Contracts\Http\Kernel as HttpKernel;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

[, $runDir, $w] = $argv;
$w = (int) $w;
$cfg = json_decode(file_get_contents("$runDir/config.json"), true);

// Boot Laravel. Dipanggil ulang tiap RECYCLE request: satu instance Laravel yang dipakai
// ribuan kali makin lambat (state menumpuk), padahal PHP-FPM sungguhan memulai Laravel
// baru di setiap request. Mirip pm.max_requests di PHP-FPM.
const RECYCLE = 500;
$boot = function () use ($cfg): array {
    $app = war_boot();
    $app->instance(MidtransService::class, new FakeMidtransService(...$cfg['midtrans']));
    if ($cfg['naive']) {
        $app->bind(OrderService::class, NaiveOrderService::class);
    }
    war_disable_binlog();

    return [$app, $app->make(HttpKernel::class)];
};
[$app, $kernel] = $boot();

// ---- Susun daftar request milik worker ini (sebelum garis start) ----
// Format: [id pembeli/order, uri, token, body]
$jobs = [];
$expected = [];

if ($cfg['phase'] === 'checkout') {
    $expected = [201, 422];
    for ($i = $w + 1; $i <= $cfg['buyers']; $i += $cfg['workers']) {
        $jobs[] = [$i, '/api/checkout', war_token($i), ['items' => war_cart($i, $cfg['type_ids'])]];
    }
} else {
    $expected = [200, 403];
    $serverKey = config('midtrans.server_key');

    if ($w === $cfg['attacker']) {
        // Penyerang: menandai order "lunas" dengan signature palsu
        foreach (DB::table('orders')->whereIn('id', $cfg['victims'])->get() as $o) {
            $jobs[] = [$o->id, '/api/midtrans/notification', null, war_notification($o, 'settlement', 'kunci-palsu')];
        }
    } else {
        // Worker dengan nomor ($w % per_group) yang sama mengirim notifikasi yang
        // SAMA untuk order yang sama = Midtrans mengirim notifikasi berkali-kali.
        $orders = DB::table('orders')->where('status', 'pending')
            ->whereRaw('id % ? = ?', [$cfg['per_group'], $w % $cfg['per_group']])
            ->orderBy('id')->get(['id', 'order_code', 'total']);
        foreach ($orders as $o) {
            $status = war_will_pay($o->id, $cfg['pay']) ? 'settlement' : 'expire';
            $jobs[] = [$o->id, '/api/midtrans/notification', null, war_notification($o, $status, $serverKey)];
        }
    }
}

// ---- Garis start: tunggu semua worker siap, lalu mulai bersamaan ----
touch("$runDir/ready/$w");
while (! is_file("$runDir/go")) {
    usleep(5000);
}
$goAt = (float) file_get_contents("$runDir/go");
while (($left = $goAt - microtime(true)) > 0.003) {
    usleep((int) ($left * 500000));
}
while (microtime(true) < $goAt) {
}

// ---- Kirim request satu per satu ----
$count = [];
$lat = [];
$rejected = [];
$errors = [];
$done = 0;
$start = $beat = microtime(true);

foreach ($jobs as [$id, $uri, $token, $body]) {
    if ($done > 0 && $done % RECYCLE === 0) {
        $app['db']->disconnect();
        $app->flush();
        [$app, $kernel] = $boot();
    }

    $server = ['HTTP_ACCEPT' => 'application/json', 'CONTENT_TYPE' => 'application/json'];
    if ($token) {
        $server['HTTP_AUTHORIZATION'] = "Bearer $token";
    }
    $request = Request::create($uri, 'POST', [], [], [], $server, json_encode($body));

    $t = hrtime(true);
    $response = $kernel->handle($request);
    $lat[] = round((hrtime(true) - $t) / 1e6, 1); // ms
    $kernel->terminate($request, $response);

    // Bersihkan state antar-request (user login, instance "scoped"),
    // seperti yang dilakukan Laravel Octane / queue worker.
    $app['auth']->forgetGuards();
    $app->forgetScopedInstances();

    $code = $response->getStatusCode();
    $count[$code] = ($count[$code] ?? 0) + 1;
    if ($code === 422) {
        $rejected[] = $id;
    } elseif (! in_array($code, $expected)) {
        $msg = $code.' '.substr((string) (json_decode($response->getContent(), true)['message'] ?? ''), 0, 200);
        $errors[$msg] = ($errors[$msg] ?? 0) + 1;
    }

    $done++;
    if (microtime(true) - $beat >= 1) { // laporkan progres tiap detik
        file_put_contents("$runDir/progress/$w", $done);
        $beat = microtime(true);
        if (is_file("$runDir/stop")) {
            break; // run.php dihentikan (Ctrl+C)
        }
    }
}

file_put_contents("$runDir/progress/$w", $done);
file_put_contents("$runDir/out/$w.json", json_encode([
    'go' => $goAt,
    'start' => $start,
    'end' => microtime(true),
    'count' => $count,
    'lat' => $lat,
    'rejected' => $rejected,
    'errors' => $errors,
    'attacker' => $w === ($cfg['attacker'] ?? -1),
    'mem_mb' => round(memory_get_peak_usage(true) / 1048576),
]));
