<?php
/**
 * Sinh dữ liệu demo bằng cách gọi CHÍNH API của hệ thống với đồng hồ giả lập, rồi xuất ra SQL.
 * Chạy qua scripts/tao-lai-du-lieu-demo.ps1 (đặt sẵn biến môi trường). Chỉ làm việc trên database smart_scheduling_demo.
 *
 *   php database/demo/tao_du_lieu_demo.php [--ngay=2026-12-17]
 */

use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

const TEN_DB = 'smart_scheduling_demo';

chdir(dirname(__DIR__, 2));
require 'vendor/autoload.php';
$app = require 'bootstrap/app.php';
$kernel = $app->make(Illuminate\Contracts\Http\Kernel::class);
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

if (DB::connection()->getDatabaseName() !== TEN_DB) {
    exit('DỪNG: đang trỏ tới database "' . DB::connection()->getDatabaseName() . '", chỉ được chạy trên ' . TEN_DB . ".\n");
}

$tuyChon = getopt('', ['ngay::']);
$D = Carbon::parse($tuyChon['ngay'] ?? '2026-12-17')->startOfDay();   // "hôm nay" của buổi demo
if ($D->dayOfWeekIso > 4) {
    exit("DỪNG: ngày demo phải từ Thứ 2 đến Thứ 5 (kịch bản cần ca cuối tuần và hạn đăng ký Thứ 6 còn ở phía trước).\n");
}
$c = config('database.connections.mysql');
(new PDO("mysql:host={$c['host']};port={$c['port']}", $c['username'], $c['password']))
    ->exec('CREATE DATABASE IF NOT EXISTS `' . TEN_DB . '` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
mt_srand(20261217);
$xacSuat = fn (int $phanTram) => mt_rand(1, 100) <= $phanTram;
$chon = fn (array $a) => $a[mt_rand(0, count($a) - 1)];
$gio = function (Carbon $t) {
    Carbon::setTestNow($t->copy());
    \Carbon\CarbonImmutable::setTestNow($t->toImmutable());
};

/* ---------- Gọi API trong tiến trình ---------- */
$loi = [];
$api = function (int $taiKhoanId, string $method, string $uri, array $body = [], bool $ghiLoi = true) use ($app, $kernel, &$loi) {
    $app['auth']->forgetGuards();
    $user = \App\Models\TaiKhoan::find($taiKhoanId);
    $app['auth']->guard('web')->setUser($user);
    $req = Request::create('/api' . $uri, $method, $method === 'GET' ? $body : [], [], [], [
        'HTTP_ACCEPT' => 'application/json', 'CONTENT_TYPE' => 'application/json',
    ], $method === 'GET' ? null : json_encode($body));
    $res = $kernel->handle($req);
    $json = json_decode($res->getContent(), true) ?? [];
    $ok = $res->getStatusCode() < 300;
    if (!$ok && $ghiLoi) {
        $khoa = $method . ' ' . preg_replace('/\d+/', '#', $uri) . ' ' . $res->getStatusCode();
        $loi[$khoa] ??= ['n' => 0, 'vd' => mb_substr($json['message'] ?? $res->getContent(), 0, 160)];
        $loi[$khoa]['n']++;
    }
    return [$ok, $json, $res->getStatusCode()];
};

echo "Tạo lại cấu trúc database " . TEN_DB . "...\n";
Artisan::call('migrate:fresh', ['--force' => true]);

/* ---------- Dữ liệu gốc ---------- */
$gio(Carbon::parse('2026-07-15 09:00'));
$matKhau = Hash::make('Password@123');
$now = Carbon::now();
$dau = ['created_at' => $now, 'updated_at' => $now];

foreach ([[1, 'Quản lý'], [2, 'Pha chế'], [3, 'Thu ngân'], [4, 'Phục vụ'], [5, 'Bảo vệ']] as [$id, $ten]) {
    DB::table('role_tags')->insert(['role_tag_id' => $id, 'ten_role' => $ten, 'trang_thai' => 'ACTIVE'] + $dau);
}
foreach ([[1, 'Ca Sáng', '06:00', '12:00', 'ACTIVE', 1], [2, 'Ca Chiều', '12:00', '17:00', 'ACTIVE', 1],
          [3, 'Ca Tối', '17:00', '22:00', 'ACTIVE', 1], [4, 'Ca Đêm', '22:00', '06:00', 'PAUSED', 1.5]] as [$id, $ten, $bd, $kt, $tt, $hs]) {
    DB::table('ca_maus')->insert(['ca_mau_id' => $id, 'ten_ca' => $ten, 'gio_bat_dau' => "$bd:00", 'gio_ket_thuc' => "$kt:00", 'he_so_luong' => $hs, 'trang_thai' => $tt] + $dau);
}

$rangBuoc = [
    'GENERAL_SETTINGS' => [
        'holidays' => [
            ['date' => '2026-09-01', 'name' => 'Nghỉ lễ Quốc khánh', 'multiplier' => 3],
            ['date' => '2026-09-02', 'name' => 'Quốc khánh 2/9', 'multiplier' => 3],
            ['date' => '2026-12-25', 'name' => 'Giáng sinh', 'multiplier' => 2],
            ['date' => '2027-01-01', 'name' => 'Tết Dương lịch', 'multiplier' => 3],
        ],
        'storeLat' => 16.0524777, 'storeLng' => 108.1713929, 'allowedRadiusMeters' => 200,
        'gracePeriodMin' => 5, 'checkInWindowMin' => 15, 'holidayMultiplier' => 1.5,
        'availabilityDeadlineDay' => 'friday', 'availabilityDeadlineTime' => '23:59',
    ],
    'MIN_REST_HOURS' => ['value' => 8, 'enabled' => true],
    'NO_NIGHT_TO_MORNING' => ['enabled' => true],
    'MAX_SHIFTS_PER_DAY' => ['value' => 1, 'enabled' => true],
    'MAX_HOURS_PER_DAY' => ['value' => 8, 'enabled' => true],
    'MAX_HOURS_PER_WEEK' => ['value' => 40, 'enabled' => true],
    'MAX_CONSECUTIVE_DAYS' => ['value' => 6, 'enabled' => true],
    'NO_SHIFT_ON_APPROVED_LEAVE' => ['enabled' => true],
    'MATCH_ROLE_TAG' => ['enabled' => true],
    'FAIR_WORKING_HOURS' => ['enabled' => true],
    'BALANCE_WEEKEND_SHIFTS' => ['enabled' => true],
    'PREFER_STAFF_AVAILABILITY' => ['enabled' => true],
    'NO_OVERLAP' => ['enabled' => true],
];
$tenRangBuoc = [
    'GENERAL_SETTINGS' => 'Cài đặt chung', 'MIN_REST_HOURS' => 'Nghỉ tối thiểu giữa hai ca', 'NO_NIGHT_TO_MORNING' => 'Không xếp ca đêm liền ca sáng',
    'MAX_SHIFTS_PER_DAY' => 'Số ca tối đa mỗi ngày', 'MAX_HOURS_PER_DAY' => 'Số giờ tối đa mỗi ngày', 'MAX_HOURS_PER_WEEK' => 'Số giờ tối đa mỗi tuần',
    'MAX_CONSECUTIVE_DAYS' => 'Số ngày làm liên tiếp tối đa', 'NO_SHIFT_ON_APPROVED_LEAVE' => 'Không xếp ca vào ngày nghỉ đã duyệt',
    'MATCH_ROLE_TAG' => 'Đúng vai trò', 'FAIR_WORKING_HOURS' => 'Chia đều giờ làm', 'BALANCE_WEEKEND_SHIFTS' => 'Cân bằng ca cuối tuần',
    'PREFER_STAFF_AVAILABILITY' => 'Ưu tiên giờ rảnh đã đăng ký', 'NO_OVERLAP' => 'Không trùng giờ ca',
];
$mem = ['FAIR_WORKING_HOURS', 'BALANCE_WEEKEND_SHIFTS', 'PREFER_STAFF_AVAILABILITY', 'GENERAL_SETTINGS'];
foreach ($rangBuoc as $ma => $giaTri) {
    DB::table('rang_buoc')->insert(['ma_rang_buoc' => $ma, 'ten_rang_buoc' => $tenRangBuoc[$ma], 'loai_rang_buoc' => in_array($ma, $mem) ? 'SOFT' : 'HARD',
        'gia_tri' => json_encode($giaTri, JSON_UNESCAPED_UNICODE)] + $dau);
}

$taoNguoi = function (int $id, string $email, string $ten, string $vaiTro, int $role, int $luong, string $tt = 'ACTIVE', bool $coTaiKhoan = true, bool $doiMk = false) use ($matKhau, $dau) {
    if ($coTaiKhoan) {
        DB::table('tai_khoans')->insert(['tai_khoan_id' => $id, 'email' => $email, 'mat_khau' => $matKhau, 'vai_tro' => $vaiTro,
            'trang_thai' => $tt === 'ACTIVE' ? 'ACTIVE' : 'LOCKED', 'must_change_password' => $doiMk ? 1 : 0] + $dau);
    }
    $duong = ['Nguyễn Văn Linh', 'Lê Duẩn', 'Điện Biên Phủ', 'Hùng Vương', 'Trần Cao Vân', 'Hà Huy Tập'];
    DB::table('nhan_viens')->insert(['nhan_vien_id' => $id, 'tai_khoan_id' => $coTaiKhoan ? $id : null, 'ho_ten' => $ten, 'role_tag_id' => $role,
        'so_dien_thoai' => sprintf('0905%06d', 100000 + $id * 37), 'dia_chi' => (10 + $id * 3) . ' ' . $duong[$id % 6] . ', Đà Nẵng',
        'ngay_sinh' => sprintf('%d-%02d-%02d', 1999 + $id % 7, 1 + $id % 12, 1 + ($id * 3) % 27),
        'loai_hop_dong' => 'PART_TIME', 'muc_luong_gio' => $luong, 'trang_thai' => $tt] + $dau);
};

$QL = 1;
$taoNguoi($QL, 'manager@example.com', 'Phạm Thu Hà', 'MANAGER', 1, 40000);
$ten = [
    // Pha chế: NV002-NV011
    2 => ['Trần Minh Anh', 'Lê Quốc Bảo', 'Nguyễn Hoài Chi', 'Võ Gia Huy', 'Đặng Thảo My', 'Phan Đức Long', 'Hồ Ngọc Lan', 'Bùi Tiến Đạt', 'Ngô Khánh Vy', 'Trương Nhật Nam'],
    // Thu ngân: NV012-NV018
    3 => ['Huỳnh Mai Phương', 'Đỗ Thanh Tùng', 'Lý Bích Ngọc', 'Mai Anh Tuấn', 'Châu Yến Nhi', 'Dương Văn Khoa', 'Tạ Quỳnh Như'],
    // Phục vụ: NV019-NV030
    4 => ['Nguyễn Tấn Phát', 'Trần Mỹ Duyên', 'Lê Hoàng Sơn', 'Phạm Kiều Trinh', 'Vũ Đình Trọng', 'Đinh Hà Giang', 'Cao Minh Trí', 'Lâm Thu Uyên', 'Tôn Bảo Khang', 'Kiều Diễm Hằng', 'Quách Gia Bảo', 'La Tường Vi'],
];
$nhanVien = [];   // nhan_vien_id => ['role' =>, 'ten' =>, 'tre' => % đi trễ]
$id = 2;
foreach ($ten as $role => $ds) {
    foreach ($ds as $t) {
        $taoNguoi($id, 'nhanvien' . ($id - 1) . '@example.com', $t, 'STAFF', $role, [2 => 25000, 3 => 24000, 4 => 22000][$role] + ($id % 4) * 1000);
        $nhanVien[$id] = ['role' => $role, 'ten' => $t, 'tre' => [4, 4, 6, 8, 22][$id % 5]];
        $id++;
    }
}
$taoNguoi(31, 'nghiviec@example.com', 'Nguyễn Văn Nghỉ Việc', 'STAFF', 4, 22000, 'INACTIVE');
$taoNguoi(32, '', 'Trần Chưa Cấp Tài Khoản', 'STAFF', 4, 22000, 'ACTIVE', false);
// Người chưa cấp tài khoản không tham gia xếp lịch lịch sử

/* Tài khoản dùng trong kịch bản demo */
$NV_A = 2;    // nhanvien1  Pha chế  – nhân vật chính
$NV_B = 3;    // nhanvien2  Pha chế  – người xin nghỉ có sẵn
$NV_C = 4;    // nhanvien3  Pha chế  – người nhận thay / nhận ca mở
$NV_SANG = 5; // nhanvien4  Pha chế  – check-in ca sáng
$NV_TOI = 12; // nhanvien11 Thu ngân – check-in ca tối

$tuanDemo = $D->copy()->startOfWeek();           // tuần chứa ngày demo (đã công bố)
$tuanSinh = $tuanDemo->copy()->addWeek();        // tuần sẽ tạo lịch trực tiếp khi demo
$nhuCau = function (Carbon $mon) {
    $ca = fn (int $s, int $pc, int $tn, int $pv) => ['shiftId' => $s, 'phaChe' => $pc, 'thuNgan' => $tn, 'phucVu' => $pv];
    return [
        'weekMonday' => $mon->toDateString(), 'useSameConfigForWeekend' => false,
        'weekdayDemand' => [$ca(1, 2, 1, 2), $ca(2, 2, 1, 2), $ca(3, 2, 1, 2)],
        'weekendDemand' => [$ca(1, 2, 2, 3), $ca(2, 2, 1, 3), $ca(3, 2, 2, 3)],
    ];
};

// Ghi thẳng vào bảng: API đăng ký ca rảnh kiểm tra hạn chót bằng giờ thật nên không giả lập được quá khứ
$guiLichRanh = function (Carbon $mon, array $boQua = []) use ($nhanVien, $xacSuat) {
    foreach ($nhanVien as $nv => $info) {
        if (in_array($nv, $boQua, true)) continue;
        $gui = Carbon::now()->subMinutes(mt_rand(0, 600));
        $dau = ['created_at' => $gui, 'updated_at' => $gui];
        $tuanId = DB::table('tuan_dang_kis')->insertGetId(['nhan_vien_id' => $nv, 'tu_ngay' => $mon->toDateString(),
            'den_ngay' => $mon->copy()->addDays(6)->toDateString(), 'trang_thai' => 'SUBMITTED', 'thoi_gian_gui' => $gui] + $dau, 'tuan_dang_ky_id');
        $banSang = $nv % 4 === 0;                 // sinh viên học buổi sáng
        $dong = [];
        for ($thu = 1; $thu <= 7; $thu++) {
            for ($ca = 1; $ca <= 3; $ca++) {
                $ban = $xacSuat(14) || ($banSang && $ca === 1 && $thu <= 3);
                $dong[] = ['tuan_dang_ky_id' => $tuanId, 'ca_mau_id' => $ca, 'thu_trong_tuan' => $thu, 'trang_thai' => $ban ? 'UNAVAILABLE' : 'AVAILABLE'] + $dau;
            }
        }
        DB::table('dang_ky_ca_kha_dungs')->insert($dong);
    }
};

$pcTuan = fn (Carbon $mon) => DB::table('phan_cong_cas')->whereBetween('ngay_lam', [$mon->toDateString(), $mon->copy()->addDays(6)->toDateString()])->get();

/* ---------- Chấm công ---------- */
$svc = app(\App\Services\ChamCongService::class);
$chamCong = function (object $pc, string $kieu) use ($svc) {
    $model = \App\Models\PhanCongCa::with(['caMau', 'lichLamViec'])->find($pc->phan_cong_ca_id);
    [$bd, $kt] = $svc->tinhKhungThoiGianCa($model);
    $vao = $bd->copy()->subMinutes(mt_rand(0, 9));
    $ra = $kt->copy()->addMinutes(mt_rand(0, 8));
    if ($kieu === 'tre') $vao = $bd->copy()->addMinutes(mt_rand(7, 35));
    if ($kieu === 've_som') $ra = $kt->copy()->subMinutes(mt_rand(12, 45));
    if ($kieu === 'thieu_ra' || $kieu === 'dang_lam') $ra = null;
    $cach = mt_rand(5, 60);
    $dong = [
        'phan_cong_ca_id' => $pc->phan_cong_ca_id, 'gio_vao' => $vao->format('Y-m-d H:i:s'), 'gio_ra' => $ra?->format('Y-m-d H:i:s'),
        'vi_tri_vao' => "Trong khu vực ($cach m)", 'vi_tri_ra' => $ra ? "Trong khu vực ($cach m)" : null,
        'khoang_cach_vao' => $cach, 'khoang_cach_ra' => $ra ? $cach : null, 'do_chinh_xac_vao' => mt_rand(6, 20), 'do_chinh_xac_ra' => $ra ? mt_rand(6, 20) : null,
        'device_id_vao' => 'dev-nv' . $pc->nhan_vien_id, 'device_id_ra' => $ra ? 'dev-nv' . $pc->nhan_vien_id : null,
        'trang_thai' => ['dung' => 'On-Time', 'tre' => 'Late', 've_som' => 'Early-Departure', 'thieu_ra' => 'Missing-Checkout', 'dang_lam' => 'In-Progress'][$kieu],
        'created_at' => $vao->format('Y-m-d H:i:s'), 'updated_at' => ($ra ?? $vao)->format('Y-m-d H:i:s'),
    ];
    DB::table('cham_congs')->insert($dong);
};

/* ---------- Nghỉ phép, đổi ca, ca trực mở ---------- */
$lyDoNghi = ['Trùng lịch thi ở trường', 'Bị sốt, cần nghỉ ngơi', 'Về quê có việc gia đình', 'Đi khám sức khỏe định kỳ', 'Tham gia hoạt động của khoa', 'Xe hỏng, không đi làm được', 'Chăm người thân nằm viện'];
$lyDoDoi = ['Trùng giờ học bù', 'Muốn đổi sang buổi khác cho tiện đi lại', 'Có hẹn gia đình', 'Cần dành buổi đó ôn thi'];

$ungVien = function (int $donId) {
    [$ok, , $ds] = app(\App\Services\XinNghiService::class)->timUngVienThayThe($donId);
    return $ok ? array_map(fn ($u) => (int) preg_replace('/\D/', '', (string) $u['id']), $ds) : [];
};

$xinNghi = function (object $pc, string $ketCuc) use ($api, $QL, $chon, $lyDoNghi, $ungVien) {
    [$ok] = $api($pc->nhan_vien_id, 'POST', '/staff/leave-requests', ['shift_id' => $pc->phan_cong_ca_id, 'reason' => $chon($lyDoNghi)], false);
    if (!$ok) return null;
    $don = (int) DB::table('yeu_cau_nghis')->max('yeu_cau_nghi_id');
    if ($ketCuc === 'cho') return $don;
    if ($ketCuc === 'huy') { $api($pc->nhan_vien_id, 'POST', "/staff/leave-requests/$don/cancel"); return $don; }
    if ($ketCuc === 'tu_choi') { $api($QL, 'POST', "/manager/leave-requests/$don/reject", ['reason' => 'Ca đó đang thiếu người, chưa thể duyệt', 'rejectReason' => 'Ca đó đang thiếu người, chưa thể duyệt']); return $don; }
    $api($QL, 'POST', "/manager/leave-requests/$don/approve", ['note' => 'Đồng ý, sẽ bố trí người thay']);
    if ($ketCuc === 'thay') {
        foreach (array_slice($ungVien($don), 0, 4) as $nv) {
            [$gan] = $api($QL, 'POST', "/manager/leave-requests/$don/assign-replacement", ['replacementId' => $nv], false);
            if ($gan) { $api($nv, 'POST', "/staff/leave-requests/$don/confirm-replacement"); break; }
        }
    } elseif ($ketCuc === 'mo_ca') {
        $api($QL, 'POST', "/manager/leave-requests/$don/open-shift", [], false);
    }
    return $don;
};

$doiCa = function (object $pc, string $ketCuc, ?int $nguoiNhan = null) use ($api, $QL, $chon, $lyDoDoi, $nhanVien) {
    $role = $nhanVien[$pc->nhan_vien_id]['role'] ?? null;
    $ungVien = array_keys(array_filter($nhanVien, fn ($v, $k) => $v['role'] === $role && $k !== (int) $pc->nhan_vien_id, ARRAY_FILTER_USE_BOTH));
    shuffle($ungVien);
    if ($nguoiNhan) $ungVien = [$nguoiNhan];
    foreach ($ungVien as $nv) {
        [$ok] = $api($pc->nhan_vien_id, 'POST', '/staff/shift-exchange', ['shift_id' => $pc->phan_cong_ca_id, 'recipient_id' => $nv, 'reason' => $chon($lyDoDoi)], false);
        if (!$ok) continue;
        $yc = (int) DB::table('yeu_cau_doi_cas')->max('doi_ca_id');
        if ($ketCuc === 'cho_dong_nghiep') return true;
        if ($ketCuc === 'dong_nghiep_tu_choi') { $api($nv, 'POST', "/staff/shift-exchange/$yc/respond", ['action' => 'decline', 'reason' => 'Hôm đó mình cũng bận']); return true; }
        $api($nv, 'POST', "/staff/shift-exchange/$yc/respond", ['action' => 'accept']);
        if ($ketCuc === 'cho_quan_ly') return true;
        $api($QL, 'POST', "/manager/shift-exchange/$yc/" . ($ketCuc === 'duyet' ? 'approve' : 'reject'),
            ['managerNote' => $ketCuc === 'duyet' ? 'Đồng ý đổi ca' : 'Đổi ca làm thiếu người có kinh nghiệm', 'reason' => 'Đổi ca làm thiếu người có kinh nghiệm', 'rejectReason' => 'Đổi ca làm thiếu người có kinh nghiệm'], false);
        return true;
    }
    return false;
};

$caMo = function (Carbon $ngay, int $caMau, int $role, int $can, int $thuong, ?int $duyet, array $nguoiNhan, string $ghiChu = '') use ($api, $QL) {
    [$ok, $j] = $api($QL, 'POST', '/manager/open-shifts', ['date' => $ngay->toDateString(), 'ca_mau_id' => $caMau, 'role_tag_id' => $role, 'needed' => $can, 'bonus' => $thuong, 'note' => $ghiChu], false);
    if (!$ok) return null;
    $ca = (int) DB::table('ca_trongs')->max('ca_trong_id');
    $daDk = [];
    foreach ($nguoiNhan as $nv) {
        [$dk] = $api($nv, 'POST', "/staff/open-shifts/$ca/claim", [], false);
        if ($dk) $daDk[] = (int) DB::table('dang_ky_ca_trongs')->where('ca_trong_id', $ca)->where('nhan_vien_id', $nv)->max('dang_ky_ca_trong_id');
        if ($duyet !== null && count($daDk) >= $duyet) break;
        if ($duyet === null && count($daDk) >= 1) break;
    }
    foreach (array_slice($daDk, 0, $duyet ?? 0) as $dk) {
        $api($QL, 'POST', "/manager/open-shifts/$ca/approve", ['registration_id' => $dk], false);
    }
    return $ca;
};

/** Nhân viên cùng vai trò chưa có ca trong ngày */
$ranh = function (Carbon $ngay, int $role) use ($nhanVien) {
    $ban = DB::table('phan_cong_cas')->where('ngay_lam', $ngay->toDateString())->pluck('nhan_vien_id')->all();
    $ds = array_keys(array_filter($nhanVien, fn ($v, $k) => $v['role'] === $role && !in_array($k, $ban), ARRAY_FILTER_USE_BOTH));
    shuffle($ds);
    return $ds;
};

/* ---------- Mô phỏng từng tuần ---------- */
$tuan = Carbon::parse('2026-07-27');
while ($tuan->lte($tuanDemo)) {
    $mon = $tuan->copy();
    echo 'Tuần ' . $mon->format('d/m') . ': ';

    $gio($mon->copy()->subDays(5)->setTime(9, 0));          // thứ Tư tuần trước
    $guiLichRanh($mon);
    $api($QL, 'POST', '/schedule/demand', $nhuCau($mon));

    $gio($mon->copy()->subDays(2)->setTime(8, 0));          // thứ Bảy: sau hạn đăng ký
    [$ok] = $api($QL, 'POST', '/schedule/auto-generate', ['weekMonday' => $mon->toDateString()]);
    if (!$ok) { echo "KHÔNG tạo được lịch\n"; break; }
    $api($QL, 'POST', '/schedule/confirm', ['weekMonday' => $mon->toDateString()]);

    $laTuanDemo = $mon->equalTo($tuanDemo);
    $gio($mon->copy()->subDay()->setTime(10, 0));           // Chủ nhật: nhân viên bắt đầu gửi yêu cầu

    $ds = $pcTuan($mon)->shuffle(mt_rand())->values();
    $coThe = $ds->filter(fn ($p) => $p->ngay_lam >= $mon->copy()->addDays(2)->toDateString()
        && (!$laTuanDemo || $p->ngay_lam < $D->toDateString())
        && !in_array((int) $p->nhan_vien_id, [$NV_A, $NV_B, $NV_C], true))->values();

    // 1-2 đơn nghỉ mỗi tuần
    $ketCuc = ['thay', 'thay', 'thay', 'mo_ca', 'tu_choi', 'huy'];
    $i = 0;
    for ($n = 0, $soDon = $xacSuat(55) ? 2 : 1; $n < $soDon && $i < $coThe->count(); $n++, $i++) {
        $xinNghi($coThe[$i], $chon($ketCuc));
    }
    // 1 yêu cầu đổi ca mỗi tuần
    $kcDoi = $chon(['duyet', 'duyet', 'duyet', 'tu_choi', 'dong_nghiep_tu_choi']);
    for (; $i < $coThe->count(); $i++) {
        if ($doiCa($coThe[$i], $kcDoi)) { $i++; break; }
    }
    // Lịch sử riêng của nhân vật chính để các trang cá nhân không trống
    $caA = $ds->filter(fn ($p) => (int) $p->nhan_vien_id === $NV_A && $p->ngay_lam >= $mon->copy()->addDays(2)->toDateString())->values();
    if ($caA->count()) {
        match ($mon->format('m-d')) {
            '08-17', '10-05' => $xinNghi($caA[0], 'thay'),
            '11-09' => $xinNghi($caA[0], 'tu_choi'),
            '09-14', '11-23' => $doiCa($caA[0], 'duyet'),
            default => null,
        };
    }

    // 1 ca trực mở (thêm người cho giờ cao điểm)
    $ngayMo = $mon->copy()->addDays($chon([4, 5, 6]));
    if (!$laTuanDemo || $ngayMo->lt($D)) {
        $role = $chon([2, 3, 4]);
        $caMo($ngayMo, $chon([1, 2, 3]), $role, 1, $chon([0, 20000, 30000, 50000]), $xacSuat(80) ? 1 : 0, array_slice($ranh($ngayMo, $role), 0, 5), 'Tăng cường giờ cao điểm cuối tuần');
    }

    // Chấm công các ca đã qua
    $hetTuan = $mon->copy()->addDays(6);
    $so = 0;
    $dsCc = $pcTuan($mon)->sortBy(['ngay_lam', 'ca_mau_id']);
    foreach ($dsCc as $pc) {
        if (!in_array($pc->trang_thai, ['CONFIRMED', 'ASSIGNED'])) continue;
        $ngay = Carbon::parse($pc->ngay_lam);
        if ($ngay->gt($D)) continue;
        if ($ngay->equalTo($D) && ($pc->ca_mau_id != 1 || in_array((int) $pc->nhan_vien_id, [$NV_A, $NV_SANG, $NV_TOI]))) continue;
        $tre = $nhanVien[$pc->nhan_vien_id]['tre'] ?? 5;
        $r = mt_rand(1, 1000);
        if ($r <= 12 && !$ngay->equalTo($D)) continue;                 // vắng không phép ~1,2%
        $kieu = $r <= 12 + $tre * 10 ? 'tre' : ($r <= 42 + $tre * 10 ? 've_som' : ($r <= 52 + $tre * 10 ? 'thieu_ra' : 'dung'));
        if ($ngay->equalTo($D)) $kieu = 'dang_lam';                            // hôm nay: đã vào, chưa ra
        $chamCong($pc, $kieu);
        $so++;
    }

    // Giải trình quên check-out: nhân viên gửi, quản lý duyệt (trừ vài ca gần ngày demo)
    $gio(($laTuanDemo ? $D->copy()->setTime(7, 30) : $hetTuan->copy()->setTime(22, 30)));
    $thieu = DB::table('cham_congs as c')->join('phan_cong_cas as p', 'p.phan_cong_ca_id', '=', 'c.phan_cong_ca_id')
        ->join('ca_maus as m', 'm.ca_mau_id', '=', 'p.ca_mau_id')->whereNull('c.gio_ra')
        ->whereBetween('p.ngay_lam', [$mon->toDateString(), min($hetTuan->toDateString(), $D->copy()->subDay()->toDateString())])
        ->get(['p.phan_cong_ca_id', 'p.nhan_vien_id', 'p.ngay_lam', 'm.gio_bat_dau', 'm.gio_ket_thuc']);
    foreach ($thieu as $k => $t) {
        [$ok] = $api($t->nhan_vien_id, 'POST', '/attendance/explanations', [
            'shift_id' => $t->phan_cong_ca_id, 'reason' => $chon(['Quên bấm check-out khi giao ca', 'Điện thoại hết pin cuối ca', 'Mạng yếu nên check-out không gửi được']),
            'proposed_in' => substr($t->gio_bat_dau, 0, 5), 'proposed_out' => substr($t->gio_ket_thuc, 0, 5),
        ], false);
        if (!$ok) continue;
        $gt = (int) DB::table('giai_trinh_cham_congs')->max('giai_trinh_id');
        if (!$laTuanDemo) $api($QL, 'POST', "/manager/attendance/explanations/$gt/approve", ['note' => 'Đã đối chiếu camera']);
    }

    foreach ([\App\Services\XinNghiService::class => 'tuDongHetHanDon', \App\Services\DoiCaService::class => 'tuDongHetHanYeuCau', \App\Services\CaTrongService::class => 'tuDongDongCaQuaHan'] as $lop => $ham) {
        if (!$laTuanDemo) app($lop)->$ham();
    }
    echo count($pcTuan($mon)) . " phân công, $so lượt chấm công\n";
    $tuan->addWeek();
}

/* ---------- Gian lận, điều chỉnh tay (mỗi tháng) rồi chốt lương ---------- */
foreach (array_unique(['2026-08', '2026-09', '2026-10', '2026-11', $D->format('Y-m')]) as $thang) {
    $dauThang = Carbon::parse("$thang-01");
    $cuoi = $dauThang->copy()->endOfMonth();
    if ($cuoi->gte($D)) $cuoi = $D->copy()->subDays(3);
    $gio($cuoi->copy()->addDay()->setTime(9, 0));
    $mau = DB::table('cham_congs as c')->join('phan_cong_cas as p', 'p.phan_cong_ca_id', '=', 'c.phan_cong_ca_id')
        ->whereBetween('p.ngay_lam', [$dauThang->toDateString(), $cuoi->toDateString()])->whereNotNull('c.gio_ra')
        ->orderBy('p.phan_cong_ca_id')->pluck('p.phan_cong_ca_id')->all();
    if (count($mau) > 20) {
        $api($QL, 'POST', '/manager/attendance/' . $mau[7] . '/fraud', ['reason' => 'Ảnh check-in không phải chụp tại cửa hàng', 'ly_do' => 'Ảnh check-in không phải chụp tại cửa hàng']);
        $pc = DB::table('phan_cong_cas as p')->join('ca_maus as m', 'm.ca_mau_id', '=', 'p.ca_mau_id')->where('phan_cong_ca_id', $mau[15])->first();
        $api($QL, 'PUT', '/manager/attendance/' . $mau[15], [
            'gio_vao' => substr($pc->gio_bat_dau, 0, 5), 'gio_ra' => substr($pc->gio_ket_thuc, 0, 5),
            'check_in' => substr($pc->gio_bat_dau, 0, 5), 'check_out' => substr($pc->gio_ket_thuc, 0, 5),
            'checkIn' => substr($pc->gio_bat_dau, 0, 5), 'checkOut' => substr($pc->gio_ket_thuc, 0, 5),
            'ly_do' => 'Máy chấm công lỗi, chỉnh theo sổ giao ca', 'reason' => 'Máy chấm công lỗi, chỉnh theo sổ giao ca',
        ]);
    }
    if ($dauThang->copy()->endOfMonth()->lt($D)) {
        $gio($dauThang->copy()->addMonth()->addDays(2)->setTime(10, 0));
        [$ok] = $api($QL, 'POST', '/manager/payroll/lock', ['from' => $dauThang->toDateString(), 'to' => $dauThang->copy()->endOfMonth()->toDateString()]);
        echo "Chốt lương $thang: " . ($ok ? 'xong' : 'LỖI') . "\n";
    }
}

/* ---------- Bối cảnh cho buổi demo ---------- */
echo 'Chuẩn bị bối cảnh ngày demo ' . $D->format('d/m/Y') . "...\n";

// Ca của các nhân vật trong ngày demo và cuối tuần (đổi người cùng vai trò đã được xếp)
$xepCa = function (int $nv, Carbon $ngay, int $caMau) use ($nhanVien, $NV_A, $NV_B, $NV_C, $NV_SANG, $NV_TOI, $D) {
    $n = $ngay->toDateString();
    $role = $nhanVien[$nv]['role'];
    $giu = DB::table('phan_cong_cas')->where('ngay_lam', $n)->where('ca_mau_id', $caMau)->where('nhan_vien_id', $nv)->first();
    DB::table('phan_cong_cas')->where('ngay_lam', $n)->where('nhan_vien_id', $nv)->when($giu, fn ($q) => $q->where('phan_cong_ca_id', '!=', $giu->phan_cong_ca_id))
        ->get()->each(function ($p) {
            DB::table('cham_congs')->where('phan_cong_ca_id', $p->phan_cong_ca_id)->delete();
            DB::table('phan_cong_cas')->where('phan_cong_ca_id', $p->phan_cong_ca_id)->delete();
        });
    $pc = $giu ?? DB::table('phan_cong_cas')->where('ngay_lam', $n)->where('ca_mau_id', $caMau)->where('trang_thai', 'CONFIRMED')
        ->whereNotIn('nhan_vien_id', [$NV_A, $NV_B, $NV_C, $NV_SANG, $NV_TOI])
        ->whereIn('nhan_vien_id', array_keys(array_filter($nhanVien, fn ($v) => $v['role'] === $role)))->first();
    if (!$pc) {   // cả hai chỗ cùng vai trò đều là nhân vật demo: thêm một người cho ca đó
        $lich = DB::table('lich_lam_viecs')->where('tu_ngay', '<=', $n)->where('den_ngay', '>=', $n)->value('lich_id');
        if (!$lich) { echo "  CẢNH BÁO: không xếp được ca cho NV$nv ngày $n\n"; return null; }
        $id = DB::table('phan_cong_cas')->insertGetId(['lich_id' => $lich, 'nhan_vien_id' => $nv, 'ca_mau_id' => $caMau,
            'ngay_lam' => $n, 'trang_thai' => 'CONFIRMED', 'created_at' => Carbon::now(), 'updated_at' => Carbon::now()], 'phan_cong_ca_id');
        return DB::table('phan_cong_cas')->where('phan_cong_ca_id', $id)->first();
    }
    DB::table('cham_congs')->where('phan_cong_ca_id', $pc->phan_cong_ca_id)->delete();
    DB::table('phan_cong_cas')->where('phan_cong_ca_id', $pc->phan_cong_ca_id)->update(['nhan_vien_id' => $nv]);
    return DB::table('phan_cong_cas')->where('phan_cong_ca_id', $pc->phan_cong_ca_id)->first();
};
$gio($D->copy()->setTime(7, 0));
$xepCa($NV_SANG, $D, 1);
$xepCa($NV_A, $D, 2);
$xepCa($NV_TOI, $D, 3);
$caXinNghi = $xepCa($NV_B, $D->copy()->addDays(2), 1);   // thứ Bảy
$xepCa($NV_A, $D->copy()->addDays(2), 2);                // ca để nhân vật chính xin nghỉ trực tiếp
$caDoi1 = $xepCa($NV_C, $D->copy()->addDay(), 3);        // thứ Sáu
DB::table('phan_cong_cas')->where('nhan_vien_id', $NV_A)->where('ngay_lam', $D->copy()->addDay()->toDateString())->delete();   // trống để nhận lời đổi ca
$gio($D->copy()->subDay()->setTime(20, 0));

// 1. Đơn nghỉ đang chờ quản lý duyệt (kèm gợi ý AI)
if ($caXinNghi) $xinNghi($caXinNghi, 'cho');

// 2. Yêu cầu đổi ca chờ quản lý duyệt
$ungVienDoi = DB::table('phan_cong_cas')->where('ngay_lam', '>', $D->toDateString())->where('ngay_lam', '<=', $tuanDemo->copy()->addDays(6)->toDateString())
    ->where('trang_thai', 'CONFIRMED')->whereNotIn('nhan_vien_id', [$NV_A, $NV_B, $NV_C, $NV_SANG, $NV_TOI])->orderBy('phan_cong_ca_id')->get();
foreach ($ungVienDoi as $p) { if ($doiCa($p, 'cho_quan_ly')) break; }
// 3. Yêu cầu đổi ca gửi tới nhân vật chính, chờ nhân vật chính phản hồi
if ($caDoi1) $doiCa($caDoi1, 'cho_dong_nghiep', $NV_A);

// 4. Ca trực mở Chủ nhật: một ca đã có người đăng ký chờ duyệt, một ca còn trống để nhận trực tiếp
$cn = $tuanDemo->copy()->addDays(6);
if ($cn->gt($D)) {
    DB::table('phan_cong_cas')->where('nhan_vien_id', $NV_A)->where('ngay_lam', $cn->toDateString())->delete();   // để nhân vật chính nhận được ca mở
    $caMo($cn, 1, 2, 1, 50000, null, array_values(array_diff($ranh($cn, 2), [$NV_A])), 'Chủ nhật đông khách, cần thêm pha chế');
    $caMo($cn, 3, 2, 1, 30000, 0, [], 'Ca tối Chủ nhật còn trống');
}

// Quên check-out: một giải trình chờ quản lý duyệt, một ca của nhân vật chính chờ tự gửi giải trình khi demo
$gio($D->copy()->setTime(7, 30));
$quenRa = function (\Illuminate\Database\Query\Builder $q) use ($D) {
    $dong = $q->join('phan_cong_cas as p', 'p.phan_cong_ca_id', '=', 'c.phan_cong_ca_id')->join('ca_maus as m', 'm.ca_mau_id', '=', 'p.ca_mau_id')
        ->where('p.ngay_lam', '<', $D->toDateString())->whereNotNull('c.gio_ra')->where('c.gian_lan', 0)
        ->whereNotIn('p.phan_cong_ca_id', DB::table('giai_trinh_cham_congs')->select('phan_cong_ca_id'))
        ->whereNotIn('p.phan_cong_ca_id', DB::table('cham_cong_dieu_chinhs')->select('phan_cong_ca_id'))
        ->orderByDesc('p.ngay_lam')->first(['c.phan_cong_ca_id', 'p.nhan_vien_id', 'p.ngay_lam', 'm.gio_bat_dau', 'm.gio_ket_thuc']);
    if ($dong) DB::table('cham_congs')->where('phan_cong_ca_id', $dong->phan_cong_ca_id)->update(['gio_ra' => null, 'vi_tri_ra' => null,
        'khoang_cach_ra' => null, 'do_chinh_xac_ra' => null, 'device_id_ra' => null, 'trang_thai' => 'Missing-Checkout']);
    return $dong;
};
$t = $quenRa(DB::table('cham_congs as c')->whereNotIn('p.nhan_vien_id', [$NV_A, $NV_B, $NV_C, $NV_SANG, $NV_TOI]));
$api($t->nhan_vien_id, 'POST', '/attendance/explanations', ['shift_id' => $t->phan_cong_ca_id, 'reason' => 'Điện thoại hết pin cuối ca, em có ký sổ giao ca',
    'proposed_in' => substr($t->gio_bat_dau, 0, 5), 'proposed_out' => substr($t->gio_ket_thuc, 0, 5)]);
$caGiaiTrinh = $quenRa(DB::table('cham_congs as c')->where('p.nhan_vien_id', $NV_A));
echo '  Ca để nhân vật chính gửi giải trình trực tiếp: ' . Carbon::parse($caGiaiTrinh->ngay_lam)->format('d/m') . "\n";

// 5. Tuần kế tiếp: đã có định biên và lịch rảnh (trừ nhân vật chính), CHƯA tạo lịch
$gio($D->copy()->subDay()->setTime(21, 0));
$api($QL, 'POST', '/schedule/demand', $nhuCau($tuanSinh));
$guiLichRanh($tuanSinh, [$NV_A]);

// Đóng các yêu cầu / ca mở đã quá hạn tính đến sáng ngày demo
app(\App\Services\XinNghiService::class)->tuDongHetHanDon();
app(\App\Services\DoiCaService::class)->tuDongHetHanYeuCau();
app(\App\Services\CaTrongService::class)->tuDongDongCaQuaHan();

// Thông báo cũ coi như đã đọc, giữ lại 2 ngày gần nhất chưa đọc
$gio($D->copy()->setTime(7, 45));
DB::table('thong_baos')->where('created_at', '<', $D->copy()->subDays(2))->update(['da_doc' => 1, 'doc_luc' => $D->copy()->subDays(2)]);
DB::table('thong_baos')->update(['da_gui_mail' => 1]);

require __DIR__ . '/xuat_sql.php';

if ($loi) {
    echo "\nCác lời gọi API không thành công (nhiều lỗi là do quy tắc nghiệp vụ chặn đúng):\n";
    foreach ($loi as $k => $v) echo "  $k x{$v['n']}: {$v['vd']}\n";
}
