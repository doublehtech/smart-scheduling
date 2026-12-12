<?php
require __DIR__ . '/../../Be_tao_lich/vendor/autoload.php';
$app = require_once __DIR__ . '/../../Be_tao_lich/bootstrap/app.php';
$kernel = $app->make(Illuminate\Contracts\Console\Kernel::class);
$kernel->bootstrap();

use App\Models\DangKyCaKhaDung;

foreach (DangKyCaKhaDung::limit(10)->get() as $d) {
    echo "ID: {$d->dang_ky_kha_dung_id} | Tuan: {$d->tuan_dang_ky_id} | CaMau: {$d->ca_mau_id} | Thu: {$d->thu_trong_tuan} | Status: {$d->trang_thai}\n";
}
