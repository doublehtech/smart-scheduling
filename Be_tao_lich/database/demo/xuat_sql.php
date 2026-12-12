<?php
/** Xuất database demo ra các file SQL theo tháng. Được nạp từ tao_du_lieu_demo.php (đã kiểm tra tên database). */

use Illuminate\Support\Facades\DB;

if (DB::connection()->getDatabaseName() !== 'smart_scheduling_demo') exit("DỪNG: sai database.\n");

$pdo = DB::connection()->getPdo();
$boQua = ['jobs', 'failed_jobs', 'job_batches', 'cache', 'cache_locks', 'sessions', 'personal_access_tokens', 'password_reset_tokens', 'migrations'];
$bang = array_map(fn ($r) => array_values((array) $r)[0], DB::select('SHOW FULL TABLES WHERE Table_type = "BASE TABLE"'));
sort($bang);

$thangCua = function (?string $ngay): string {
    $m = (int) substr((string) $ngay, 5, 2);
    $nam = (int) substr((string) $ngay, 0, 4);
    if ($nam > 2026) return '12';
    return sprintf('%02d', min(12, max(8, $m)));      // tuần cuối tháng 7 gộp vào tháng 8
};
$ngayPc = DB::table('phan_cong_cas')->pluck('ngay_lam', 'phan_cong_ca_id')->all();
$tuanDk = DB::table('tuan_dang_kis')->pluck('tu_ngay', 'tuan_dang_ky_id')->all();
$ngayCaMo = DB::table('ca_trongs')->pluck('ngay_lam', 'ca_trong_id')->all();

$nhom = function (string $t, object $r) use ($thangCua, $ngayPc, $tuanDk, $ngayCaMo): string {
    return match ($t) {
        'rang_buoc' => str_starts_with($r->ma_rang_buoc, 'WEEKLY_DEMAND_') ? $thangCua(substr($r->ma_rang_buoc, 14)) : 'goc',
        'lich_lam_viecs', 'tuan_dang_kis', 'bang_luongs', 'yeu_cau_nghis' => $thangCua($r->tu_ngay),
        'nhu_cau_cas', 'phan_cong_cas', 'ca_trongs' => $thangCua($r->ngay_lam),
        'cham_congs', 'cham_cong_dieu_chinhs', 'giai_trinh_cham_congs' => $thangCua($ngayPc[$r->phan_cong_ca_id] ?? $r->created_at),
        'dang_ky_ca_kha_dungs' => $thangCua($tuanDk[$r->tuan_dang_ky_id]),
        'dang_ky_ca_trongs' => $thangCua($ngayCaMo[$r->ca_trong_id]),
        'yeu_cau_doi_cas' => $thangCua($ngayPc[$r->ca_gui_id] ?? $r->created_at),
        'thong_baos' => $thangCua($r->created_at),
        default => 'goc',
    };
};

$giaTri = function ($v) use ($pdo) {
    if ($v === null) return 'NULL';
    if (is_int($v) || is_float($v)) return (string) $v;
    return str_replace(["\r", "\n"], ['\\r', '\\n'], $pdo->quote((string) $v));
};

$du = [];   // nhom => bang => [dòng]
foreach ($bang as $t) {
    if (in_array($t, $boQua, true)) continue;
    foreach (DB::table($t)->get() as $r) {
        $du[$nhom($t, $r)][$t][] = '(' . implode(',', array_map($giaTri, (array) $r)) . ')';
    }
}

$thuMuc = __DIR__ . ($GLOBALS['D']->toDateString() === '2026-12-17' ? '/sql' : '/sql_tap');   // bản tập không ghi đè bản chính thức
@mkdir($thuMuc, 0777, true);
array_map('unlink', glob("$thuMuc/*.sql"));

$dauFile = fn (string $moTa) => "-- Smart Scheduling – dữ liệu demo ngày " . $GLOBALS['D']->format('d/m/Y') . "\n-- $moTa\n-- Mật khẩu mọi tài khoản: Password@123\nSET NAMES utf8mb4;\nSET FOREIGN_KEY_CHECKS = 0;\nSET UNIQUE_CHECKS = 0;\n\n";
$cuoiFile = "\nSET FOREIGN_KEY_CHECKS = 1;\nSET UNIQUE_CHECKS = 1;\n";

// 00: cấu trúc
$ct = '';
foreach ($bang as $t) {
    $create = (array) DB::select("SHOW CREATE TABLE `$t`")[0];
    $ct .= "DROP TABLE IF EXISTS `$t`;\n" . preg_replace('/ AUTO_INCREMENT=\d+/', '', $create['Create Table']) . ";\n\n";
}
$mig = DB::table('migrations')->get()->map(fn ($r) => '(' . implode(',', array_map($giaTri, (array) $r)) . ')')->implode(",\n");
$ct .= "INSERT INTO `migrations` VALUES\n$mig;\n";

$phan = ['00_cau_truc.sql' => ['Cấu trúc bảng. XÓA và tạo lại toàn bộ bảng trong database đang chọn.', $ct]];
$ten = ['goc' => ['01_du_lieu_goc.sql', 'Tài khoản, nhân viên, vai trò, ca mẫu, ràng buộc']];
foreach (['08', '09', '10', '11', '12'] as $i => $m) {
    $ten[$m] = [sprintf('%02d_thang_%s.sql', $i + 2, $m), "Dữ liệu tháng $m/2026"];
}
foreach ($ten as $khoa => [$file, $moTa]) {
    $noiDung = '';
    foreach ($du[$khoa] ?? [] as $t => $dong) {
        $cot = '`' . implode('`,`', \Illuminate\Support\Facades\Schema::getColumnListing($t)) . '`';
        foreach (array_chunk($dong, 200) as $cum) {
            $noiDung .= "INSERT INTO `$t` ($cot) VALUES\n" . implode(",\n", $cum) . ";\n";
        }
        $noiDung .= "\n";
    }
    $phan[$file] = [$moTa, $noiDung];
}

$dayDu = $dauFile('BẢN ĐẦY ĐỦ: nạp một file là đủ. XÓA và tạo lại toàn bộ bảng.');
foreach ($phan as $file => [$moTa, $noiDung]) {
    file_put_contents("$thuMuc/$file", $dauFile($moTa) . $noiDung . $cuoiFile);
    $dayDu .= "-- ===== $file =====\n" . $noiDung . "\n";
}
file_put_contents("$thuMuc/DEMO_DAY_DU.sql", $dayDu . $cuoiFile);

echo "\nĐã xuất vào $thuMuc:\n";
foreach (glob("$thuMuc/*.sql") as $f) printf("  %-22s %6d KB\n", basename($f), filesize($f) / 1024);
