<?php
/**
 * Nạp SQL demo. CHỈ ghi vào database smart_scheduling_demo (tự tạo nếu chưa có); database thật không bị đụng.
 *
 *   php database/demo/nap.php                      nạp bản đầy đủ sql/DEMO_DAY_DU.sql
 *   php database/demo/nap.php sql/00_cau_truc.sql sql/01_du_lieu_goc.sql sql/02_thang_08.sql ...
 */
const TEN_DB = 'smart_scheduling_demo';

chdir(dirname(__DIR__, 2));
require 'vendor/autoload.php';
$app = require 'bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
$c = config('database.connections.mysql');

$files = array_slice($argv, 1) ?: ['sql/DEMO_DAY_DU.sql'];
foreach ($files as $i => $f) {
    $files[$i] = is_file($f) ? $f : __DIR__ . '/' . $f;
    if (!is_file($files[$i])) exit("Khong tim thay file: $f\n");
}

$pdo = new PDO("mysql:host={$c['host']};port={$c['port']};charset=utf8mb4", $c['username'], $c['password'],
    [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::MYSQL_ATTR_MULTI_STATEMENTS => true]);
$pdo->exec('CREATE DATABASE IF NOT EXISTS `' . TEN_DB . '` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
$pdo->exec('USE `' . TEN_DB . '`');

foreach ($files as $f) {
    $st = $pdo->query(file_get_contents($f));
    do {} while ($st->nextRowset());       // lỗi ở câu lệnh nào cũng được ném ra tại đây
    echo 'Da nap ' . basename($f) . "\n";
}
foreach (['tai_khoans', 'phan_cong_cas', 'cham_congs'] as $t) {
    echo "  $t: " . $pdo->query("SELECT COUNT(*) FROM `$t`")->fetchColumn() . "\n";
}
