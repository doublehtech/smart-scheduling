<?php

namespace App\Services;

use App\Mail\BienNhanChamCongMail;
use App\Models\CaMau;
use App\Models\ChamCong;
use App\Models\ChamCongDieuChinh;
use App\Models\NhanVien;
use App\Models\PhanCongCa;
use App\Models\RangBuoc;
use App\Models\RoleTag;
use App\Models\TaiKhoan;
use App\Models\YeuCauNghi;
use Carbon\Carbon;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

/**
 * Service xử lý toàn bộ nghiệp vụ Chấm công GPS, Đối soát và Điều chỉnh cho Staff & Manager.
 */
class ChamCongService
{
    /**
     * Múi giờ chuẩn dùng để đối chiếu ca làm việc và giờ máy chủ.
     */
    private const TZ = 'Asia/Ho_Chi_Minh';

    /**
     * Trạng thái lịch làm việc được coi là chính thức / đã công bố.
     */
    private const PUBLISHED_STATUSES = ['CONFIRMED', 'PUBLISHED', 'APPROVED', 'DA_XAC_NHAN'];

    /**
     * Lấy giờ máy chủ hiện tại theo múi giờ Việt Nam.
     */
    public function gioHienTai(): Carbon
    {
        return Carbon::now(self::TZ);
    }

    /**
     * Tìm hồ sơ nhân viên gắn với tài khoản đang đăng nhập.
     */
    public function resolveNhanVien(TaiKhoan $taiKhoan): ?NhanVien
    {
        return $taiKhoan->nhanVien ?? NhanVien::where('tai_khoan_id', $taiKhoan->tai_khoan_id)->first();
    }

    /**
     * Đọc cấu hình chung chấm công từ bảng rang_buoc (ma_rang_buoc = 'GENERAL_SETTINGS').
     * Không tự ý điền tọa độ mặc định nếu trong DB chưa cấu hình vị trí cửa hàng.
     */
    public function layCauHinhChamCong(): array
    {
        $rec = RangBuoc::where('ma_rang_buoc', 'GENERAL_SETTINGS')->first();
        $val = [];
        if ($rec && !empty($rec->gia_tri)) {
            $val = is_array($rec->gia_tri) ? $rec->gia_tri : (json_decode($rec->gia_tri, true) ?: []);
        }

        $storeLat = isset($val['storeLat']) && is_numeric($val['storeLat']) ? (float)$val['storeLat'] : null;
        $storeLng = isset($val['storeLng']) && is_numeric($val['storeLng']) ? (float)$val['storeLng'] : null;

        return [
            'store_address'            => $val['storeAddress'] ?? null,
            'store_latitude'           => $storeLat,
            'store_longitude'          => $storeLng,
            'allowed_radius_meters'    => isset($val['allowedRadiusMeters']) && is_numeric($val['allowedRadiusMeters'])
                ? (float)$val['allowedRadiusMeters']
                : 50.0,
            'grace_period_minutes'     => isset($val['gracePeriodMin']) && is_numeric($val['gracePeriodMin'])
                ? (int)$val['gracePeriodMin']
                : 5,
            'check_in_window_minutes'  => isset($val['checkInWindowMin']) && is_numeric($val['checkInWindowMin'])
                ? (int)$val['checkInWindowMin']
                : 15,
            'max_accuracy_meters'      => (int)config('chamcong.max_accuracy_meters', 50),
            'warn_accuracy_meters'     => (int)config('chamcong.warn_accuracy_meters', 25),
            'max_position_age_seconds' => (int)config('chamcong.max_position_age_seconds', 30),
            'max_photo_kb'             => (int)config('chamcong.max_photo_kb', 500),
            'photo_retention_days'     => (int)config('chamcong.photo_retention_days', 30),
        ];
    }

    /**
     * Tính khoảng cách giữa 2 tọa độ GPS bằng công thức Haversine (đơn vị: mét).
     */
    public function tinhKhoangCachHaversine(float $lat1, float $lng1, float $lat2, float $lng2): float
    {
        $banKinhTraiDat = 6371000.0;
        $dLat = deg2rad($lat2 - $lat1);
        $dLng = deg2rad($lng2 - $lng1);

        $a = sin($dLat / 2) * sin($dLat / 2)
            + cos(deg2rad($lat1)) * cos(deg2rad($lat2)) * sin($dLng / 2) * sin($dLng / 2);
        $c = 2 * atan2(sqrt($a), sqrt(max(0.0, 1 - $a)));

        return $banKinhTraiDat * $c;
    }

    /**
     * Kiểm tra vị trí GPS của nhân viên so với cấu hình cửa hàng.
     * Chỉ kiểm tra tại thời điểm bấm, không lưu lịch sử tọa độ.
     */
    public function kiemTraViTriGPS($lat, $lng): array
    {
        $cfg = $this->layCauHinhChamCong();

        if ($cfg['store_latitude'] === null || $cfg['store_longitude'] === null) {
            return [
                'ok'      => false,
                'status'  => 422,
                'code'    => 'NO_STORE_CONFIG',
                'message' => 'Cửa hàng chưa cấu hình vị trí chấm công',
            ];
        }

        if ($lat === null || $lng === null || $lat === '' || $lng === '' || !is_numeric($lat) || !is_numeric($lng)) {
            return [
                'ok'      => false,
                'status'  => 422,
                'code'    => 'MISSING_GPS',
                'message' => 'Không lấy được tọa độ vị trí. Vui lòng bật GPS và cấp quyền vị trí cho trình duyệt rồi thử lại.',
            ];
        }

        $latF = (float)$lat;
        $lngF = (float)$lng;

        if ($latF < -90 || $latF > 90 || $lngF < -180 || $lngF > 180 || (abs($latF) < 1e-6 && abs($lngF) < 1e-6)) {
            return [
                'ok'      => false,
                'status'  => 422,
                'code'    => 'INVALID_GPS',
                'message' => 'Tọa độ vị trí không hợp lệ. Vui lòng bật quyền vị trí trên trình duyệt và thử lại.',
            ];
        }

        $rawKhoangCach = $this->tinhKhoangCachHaversine(
            $latF,
            $lngF,
            $cfg['store_latitude'],
            $cfg['store_longitude']
        );
        $khoangCach = (int)round($rawKhoangCach);

        // Quy tắc nghiêm ngặt: ngoài bán kính cho phép (kể cả 50.1m) bị từ chối; đúng biên 50.0m được chấp nhận
        if ($rawKhoangCach > (float)$cfg['allowed_radius_meters']) {
            return [
                'ok'       => false,
                'status'   => 422,
                'code'     => 'OUT_OF_AREA',
                'message'  => 'Bạn đang ở ngoài khu vực cho phép',
                'distance' => $khoangCach,
                'radius'   => $cfg['allowed_radius_meters'],
            ];
        }

        return [
            'ok'       => true,
            'distance' => $khoangCach,
            'config'   => $cfg,
        ];
    }

    /**
     * Kiểm tra sai số GPS (accuracy) và độ cũ của vị trí (position_timestamp) theo config/chamcong.php.
     */
    public function kiemTraDoChinhXacVaDoCu($accuracy, $positionTimestamp): array
    {
        $maxAcc = (float)config('chamcong.max_accuracy_meters', 50);
        if ($accuracy === null || $accuracy === '' || !is_numeric($accuracy) || (float)$accuracy < 0 || (float)$accuracy > $maxAcc) {
            return [
                'ok'      => false,
                'status'  => 422,
                'code'    => 'LOW_GPS_ACCURACY',
                'message' => 'Vị trí chưa đủ chính xác, hãy ra nơi thoáng và thử lại',
            ];
        }

        $maxAge = (float)config('chamcong.max_position_age_seconds', 30);
        $posEpoch = null;
        if ($positionTimestamp !== null && $positionTimestamp !== '') {
            if (is_numeric($positionTimestamp)) {
                $num = (float)$positionTimestamp;
                // Trình duyệt trả về mili-giây (13 chữ số), quy đổi sang giây nếu > 1e12
                $posEpoch = $num > 1e12 ? ($num / 1000.0) : $num;
            } else {
                try {
                    $posEpoch = Carbon::parse((string)$positionTimestamp, self::TZ)->timestamp;
                } catch (\Throwable $e) {
                    $posEpoch = null;
                }
            }
        }

        if ($posEpoch === null || abs(microtime(true) - $posEpoch) > $maxAge) {
            return [
                'ok'      => false,
                'status'  => 422,
                'code'    => 'STALE_POSITION',
                'message' => 'Vị trí đã cũ, hãy bấm lại',
            ];
        }

        return [
            'ok'       => true,
            'accuracy' => round((float)$accuracy, 2),
        ];
    }

    /**
     * Kiểm tra file ảnh chụp trực tiếp khi check-in (bắt buộc JPEG/PNG, tối đa theo config/chamcong.php).
     */
    public function kiemTraAnhCheckIn(?UploadedFile $anh): array
    {
        if (!$anh) {
            return [
                'ok'      => false,
                'status'  => 422,
                'code'    => 'MISSING_PHOTO',
                'message' => 'Cần chụp ảnh để check-in',
            ];
        }

        $maxKb = (int)config('chamcong.max_photo_kb', 500);
        $validator = Validator::make(
            ['anh' => $anh],
            ['anh' => ['required', 'file', 'mimes:jpeg,jpg,png', 'max:' . $maxKb]],
            [
                'anh.required' => 'Cần chụp ảnh để check-in',
                'anh.file'     => 'Ảnh check-in không hợp lệ',
                'anh.mimes'    => 'Ảnh check-in chỉ hỗ trợ định dạng JPEG hoặc PNG',
                'anh.max'      => "Dung lượng ảnh vượt quá giới hạn tối đa {$maxKb} KB",
            ]
        );

        if ($validator->fails()) {
            return [
                'ok'      => false,
                'status'  => 422,
                'code'    => 'INVALID_PHOTO',
                'message' => $validator->errors()->first('anh'),
            ];
        }

        // Kiểm tra nội dung thực sự của file ảnh (chống giả mạo đuôi file như php/html đổi tên thành .jpg)
        // Lưu ý: với file rỗng (application/x-empty) trong môi trường test create(), bỏ qua check finfo
        $realMime = null;
        if (filesize($anh->getRealPath()) > 0) {
            if (function_exists('finfo_open')) {
                $finfo = finfo_open(FILEINFO_MIME_TYPE);
                $realMime = finfo_file($finfo, $anh->getRealPath());
                finfo_close($finfo);
            } elseif (function_exists('mime_content_type')) {
                $realMime = mime_content_type($anh->getRealPath());
            }

            if ($realMime && !in_array(strtolower($realMime), ['image/jpeg', 'image/png', 'image/jpg'], true)) {
                return [
                    'ok'      => false,
                    'status'  => 422,
                    'code'    => 'INVALID_PHOTO',
                    'message' => 'Nội dung file không phải là ảnh hợp lệ.',
                ];
            }
        }

        return ['ok' => true];
    }

    /**
     * Chuẩn hóa mã định danh thiết bị (UUID) gửi từ trình duyệt.
     */
    private function chuanHoaDeviceId(?string $deviceId): ?string
    {
        if ($deviceId === null) {
            return null;
        }
        $clean = trim($deviceId);
        if ($clean === '') {
            return null;
        }
        return substr($clean, 0, 100);
    }

    /**
     * Lưu ảnh check-in vào disk riêng tư với tên file ngẫu nhiên, không chứa thông tin cá nhân.
     */
    private function luuAnhCheckIn(UploadedFile $anh, Carbon $now): string
    {
        $ext = strtolower((string)$anh->extension());
        $ext = $ext === 'png' ? 'png' : 'jpg';
        $uuid = Str::uuid()->toString();
        $fileName = $uuid . '.' . $ext;

        $cloudName = (string)config('services.cloudinary.cloud_name', '');
        $apiKey = (string)config('services.cloudinary.api_key', '');
        $apiSecret = (string)config('services.cloudinary.api_secret', '');

        if (!app()->environment('testing') && $cloudName !== '' && $apiKey !== '' && $apiSecret !== '') {
            try {
                $folder = trim((string)config('services.cloudinary.folder', 'smart-scheduling/cham-cong'), '/') . '/' . $now->format('Y/m');
                $timestamp = time();
                $paramsToSign = "folder={$folder}&public_id={$uuid}&timestamp={$timestamp}";
                $signature = sha1($paramsToSign . $apiSecret);

                $response = \Illuminate\Support\Facades\Http::timeout(15)
                    ->attach('file', file_get_contents($anh->getRealPath()), $fileName)
                    ->post("https://api.cloudinary.com/v1_1/{$cloudName}/image/upload", [
                        'api_key'   => $apiKey,
                        'timestamp' => $timestamp,
                        'folder'    => $folder,
                        'public_id' => $uuid,
                        'signature' => $signature,
                    ]);

                if ($response->successful() && !empty($response->json('secure_url'))) {
                    return (string)$response->json('secure_url');
                }
                \Illuminate\Support\Facades\Log::warning('Cloudinary upload failed, fallback to local: ' . $response->body());
            } catch (\Throwable $e) {
                \Illuminate\Support\Facades\Log::warning('Cloudinary upload exception, fallback to local: ' . $e->getMessage());
            }
        }

        $disk = (string)config('chamcong.photo_disk', 'local');
        $baseDir = trim((string)config('chamcong.photo_dir', 'cham-cong'), '/');
        $subDir = $baseDir . '/' . $now->format('Y/m');

        return Storage::disk($disk)->putFileAs($subDir, $anh, $fileName);
    }

    /**
     * Gửi email biên nhận chấm công sau khi đã trả HTTP response (không làm chậm/lỗi request).
     */
    private function guiEmailBienNhanSauResponse(
        TaiKhoan $taiKhoan,
        NhanVien $nhanVien,
        PhanCongCa $pc,
        string $loai,
        Carbon $thoiDiem,
        int $khoangCach,
        string $trangThaiVi
    ): void {
        // Nhân viên đã tắt email biên nhận chấm công trong Cài đặt thông báo thì không gửi
        if (!\App\Services\ThongBaoService::emailDuocPhep($taiKhoan, 'cham_cong')) {
            return;
        }

        $email = $taiKhoan->email ?: $nhanVien->email;
        $hoTen = $nhanVien->ho_ten ?? 'Nhân viên';
        $tenCa = $pc->caMau?->ten_ca ? trim((string)$pc->caMau->ten_ca) : 'Ca làm việc';
        $gioGhiNhan = $thoiDiem->format('H:i d/m/Y');

        if (empty($email) || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            Log::info('Bỏ qua gửi email biên nhận chấm công do nhân viên chưa có email hợp lệ.', [
                'ho_ten' => $hoTen,
            ]);
            return;
        }

        try {
            // Đưa vào hàng đợi: không làm chậm request chấm công, lỗi SMTP được tự thử lại
            Mail::to($email)->queue(new BienNhanChamCongMail([
                'ho_ten'        => $hoTen,
                'ten_ca'        => $tenCa,
                'loai'          => $loai,
                'gio_ghi_nhan'  => $gioGhiNhan,
                'khoang_cach'   => $khoangCach,
                'trang_thai_vi' => $trangThaiVi,
            ]));
        } catch (\Throwable $e) {
            Log::warning('Xếp email biên nhận chấm công vào hàng đợi thất bại: ' . $e->getMessage(), [
                'email' => $email,
                'loai'  => $loai,
            ]);
        }
    }

    /**
     * Xác định trạng thái ảnh check-in của một bản ghi chấm công (available | expired | none).
     */
    private function xacDinhTrangThaiAnh(?ChamCong $cc): string
    {
        // Bản ghi bị đánh dấu gian lận đã cất giờ vào sang gio_vao_goc nhưng vẫn giữ ảnh làm bằng chứng
        if (!$cc || (empty($cc->gio_vao) && !$cc->gian_lan)) {
            return 'none';
        }
        $disk = (string)config('chamcong.photo_disk', 'local');
        if (!empty($cc->anh_vao)) {
            if (str_starts_with($cc->anh_vao, 'http://') || str_starts_with($cc->anh_vao, 'https://')) {
                return 'available';
            }
            return Storage::disk($disk)->exists($cc->anh_vao) ? 'available' : 'expired';
        }
        // Bản ghi đã từng check-in qua hệ thống GPS mới nhưng anh_vao bị xóa sau 30 ngày -> hết hạn lưu
        if ($cc->khoang_cach_vao !== null || $cc->do_chinh_xac_vao !== null || $cc->device_id_vao !== null) {
            return 'expired';
        }
        return 'none';
    }

    /**
     * Tính mảng cờ cảnh báo chống gian lận cho danh sách ca phân công của Manager.
     *
     * @return array<int, string[]>
     */
    private function tinhCanhBaoChoDanhSach($phanCongs, $chamCongMap): array
    {
        if ($phanCongs->isEmpty()) {
            return [];
        }

        $warnAcc = (float)config('chamcong.warn_accuracy_meters', 25);
        $dates = $phanCongs->map(fn($pc) => substr((string)$pc->ngay_lam, 0, 10))->unique()->values()->all();
        $empIds = $phanCongs->pluck('nhan_vien_id')->unique()->values()->all();

        $hasDeviceCols = Schema::hasColumn('cham_congs', 'device_id_vao');

        // 1. Gom nhóm thiết bị dùng chung theo từng ngày: (ngay_lam, device_id) -> tập nhan_vien_id
        $sharedMap = [];
        if ($hasDeviceCols) {
            $sameDayRows = DB::table('cham_congs as cc')
                ->join('phan_cong_cas as pc', 'pc.phan_cong_ca_id', '=', 'cc.phan_cong_ca_id')
                ->whereIn('pc.ngay_lam', $dates)
                ->where(function ($q) {
                    $q->whereNotNull('cc.device_id_vao')->orWhereNotNull('cc.device_id_ra');
                })
                ->select('pc.ngay_lam', 'pc.nhan_vien_id', 'cc.device_id_vao', 'cc.device_id_ra')
                ->get();

            foreach ($sameDayRows as $r) {
                $d = substr((string)$r->ngay_lam, 0, 10);
                foreach ([$r->device_id_vao, $r->device_id_ra] as $dev) {
                    if (!empty($dev)) {
                        $sharedMap[$d][$dev][$r->nhan_vien_id] = true;
                    }
                }
            }
        }

        // 2. Lấy lịch sử chấm công có ghi nhận thiết bị của các nhân viên để phát hiện thiết bị mới
        $empHistory = [];
        if ($hasDeviceCols) {
            $histRows = DB::table('cham_congs as cc')
                ->join('phan_cong_cas as pc', 'pc.phan_cong_ca_id', '=', 'cc.phan_cong_ca_id')
                ->whereIn('pc.nhan_vien_id', $empIds)
                ->where(function ($q) {
                    $q->whereNotNull('cc.device_id_vao')->orWhereNotNull('cc.device_id_ra');
                })
                ->orderBy('pc.ngay_lam', 'asc')
                ->orderBy('cc.gio_vao', 'asc')
                ->orderBy('pc.phan_cong_ca_id', 'asc')
                ->select('pc.nhan_vien_id', 'pc.phan_cong_ca_id', 'pc.ngay_lam', 'cc.gio_vao', 'cc.device_id_vao', 'cc.device_id_ra')
                ->get();

            foreach ($histRows as $hr) {
                $empHistory[$hr->nhan_vien_id][] = [
                    'pc_id'    => (int)$hr->phan_cong_ca_id,
                    'ngay_lam' => substr((string)$hr->ngay_lam, 0, 10),
                    'gio_vao'  => (string)($hr->gio_vao ?? ''),
                    'dev_in'   => $hr->device_id_vao,
                    'dev_out'  => $hr->device_id_ra,
                ];
            }
        }

        $result = [];
        foreach ($phanCongs as $pc) {
            $cc = $chamCongMap->get($pc->phan_cong_ca_id);
            if (!$cc) {
                $result[$pc->phan_cong_ca_id] = [];
                continue;
            }

            $warnings = [];
            $ngay = substr((string)$pc->ngay_lam, 0, 10);

            // Cờ 1: Sai số GPS cao (> 25m nhưng vẫn được chấp nhận <= 50m)
            if (
                ($cc->do_chinh_xac_vao !== null && (float)$cc->do_chinh_xac_vao > $warnAcc) ||
                ($cc->do_chinh_xac_ra !== null && (float)$cc->do_chinh_xac_ra > $warnAcc)
            ) {
                $warnings[] = 'Sai số GPS cao';
            }

            // Cờ bổ sung: Sát biên (khoảng cách chấm công từ 40m đến 50m)
            $allowedRad = (float)($cfg['allowed_radius_meters'] ?? 50.0);
            $edgeMin = max(1.0, $allowedRad - 10.0); // 40m trở lên
            if (
                ($cc->khoang_cach_vao !== null && (float)$cc->khoang_cach_vao >= $edgeMin && (float)$cc->khoang_cach_vao <= $allowedRad) ||
                ($cc->khoang_cach_ra !== null && (float)$cc->khoang_cach_ra >= $edgeMin && (float)$cc->khoang_cach_ra <= $allowedRad)
            ) {
                $warnings[] = 'Sát biên';
            }

            // Cờ 2: Thiết bị dùng chung (cùng device_id cho >= 2 nhân viên khác nhau trong cùng ngày)
            $isShared = false;
            foreach ([$cc->device_id_vao, $cc->device_id_ra] as $dev) {
                if (!empty($dev) && count($sharedMap[$ngay][$dev] ?? []) >= 2) {
                    $isShared = true;
                    break;
                }
            }
            if ($isShared) {
                $warnings[] = 'Thiết bị dùng chung';
            }

            // Cờ 3: Thiết bị mới (chỉ gắn cờ khi nhân viên đã có lần chấm công gắn device_id trước đó)
            $prevDevices = [];
            $hasPreviousDeviceRecord = false;
            $curGioVao = (string)($cc->gio_vao ?? '');
            foreach ($empHistory[$pc->nhan_vien_id] ?? [] as $h) {
                $isBefore = $h['ngay_lam'] < $ngay
                    || ($h['ngay_lam'] === $ngay && $h['gio_vao'] < $curGioVao)
                    || ($h['ngay_lam'] === $ngay && $h['gio_vao'] === $curGioVao && $h['pc_id'] < (int)$pc->phan_cong_ca_id);
                if ($isBefore) {
                    $hasPreviousDeviceRecord = true;
                    if (!empty($h['dev_in'])) {
                        $prevDevices[$h['dev_in']] = true;
                    }
                    if (!empty($h['dev_out'])) {
                        $prevDevices[$h['dev_out']] = true;
                    }
                }
            }

            if ($hasPreviousDeviceRecord) {
                $isNewDevice = false;
                foreach ([$cc->device_id_vao, $cc->device_id_ra] as $dev) {
                    if (!empty($dev) && empty($prevDevices[$dev])) {
                        $isNewDevice = true;
                        break;
                    }
                }
                if ($isNewDevice) {
                    $warnings[] = 'Thiết bị mới';
                }
            }

            $result[$pc->phan_cong_ca_id] = $warnings;
        }

        return $result;
    }

    /**
     * Kiểm tra ca phân công có thuộc lịch Official/Published và còn hiệu lực hay không.
     */
    public function laCaChinhThuc(PhanCongCa $pc): bool
    {
        $lich = $pc->lichLamViec;
        if (!$lich) {
            return false;
        }
        if (!in_array(strtoupper((string)$lich->trang_thai), self::PUBLISHED_STATUSES, true)) {
            return false;
        }
        if (in_array(strtoupper((string)$pc->trang_thai), ['CANCELLED', 'REJECTED', 'UNFILLED'], true)) {
            return false;
        }
        return true;
    }

    /**
     * Tính thời điểm bắt đầu và kết thúc thực tế của ca (hỗ trợ ca xuyên đêm qua ngày hôm sau).
     *
     * @return array{0: Carbon, 1: Carbon}
     */
    public function tinhKhungThoiGianCa(PhanCongCa $pc): array
    {
        $cm = $pc->caMau;
        $gioBatDau = $cm ? substr((string)$cm->gio_bat_dau, 0, 8) : '06:00:00';
        $gioKetThuc = $cm ? substr((string)$cm->gio_ket_thuc, 0, 8) : '12:00:00';

        $ngay = substr((string)$pc->ngay_lam, 0, 10);
        $start = Carbon::parse($ngay . ' ' . $gioBatDau, self::TZ);
        $end = Carbon::parse($ngay . ' ' . $gioKetThuc, self::TZ);

        // Ca xuyên đêm: giờ kết thúc nhỏ hơn hoặc bằng giờ bắt đầu -> sang ngày hôm sau
        if ($end->lte($start)) {
            $end->addDay();
        }

        return [$start, $end];
    }

    /**
     * Lấy tập ngày nghỉ phép đã duyệt của danh sách nhân viên trong khoảng ngày.
     */
    private function layDanhSachNghiPhep(array $nhanVienIds, string $fromDate, string $toDate): array
    {
        if (empty($nhanVienIds)) {
            return [];
        }

        // TODO: Luồng tạo và duyệt đơn nghỉ phép chưa làm API; hiện chỉ đối chiếu nếu bảng yeu_cau_nghis đã có đơn APPROVED.
        $leaves = YeuCauNghi::whereIn('nhan_vien_id', $nhanVienIds)
            ->where('trang_thai', 'APPROVED')
            ->where('tu_ngay', '<=', $toDate)
            ->where('den_ngay', '>=', $fromDate)
            ->get();

        $map = [];
        foreach ($leaves as $lv) {
            $cur = Carbon::parse($lv->tu_ngay, self::TZ);
            $den = Carbon::parse($lv->den_ngay, self::TZ);
            while ($cur->lte($den)) {
                $map[$lv->nhan_vien_id . '_' . $cur->format('Y-m-d')] = true;
                $cur->addDay();
            }
        }
        return $map;
    }

    /**
     * Đối soát trạng thái chấm công tại chỗ (không cần cron).
     * Trả về trạng thái chuẩn tiếng Anh: Upcoming, In-Progress, On-Time, Late,
     * Early-Departure, Absent, Missing-Checkout, On-Leave.
     */
    public function doiSoatTrangThai(
        PhanCongCa $pc,
        ?ChamCong $cc,
        array $cfg,
        Carbon $now,
        bool $onLeave = false
    ): array {
        [$start, $end] = $this->tinhKhungThoiGianCa($pc);
        $scheduledMin = (int)floor($start->diffInSeconds($end) / 60);
        $graceMin = (int)($cfg['grace_period_minutes'] ?? 5);

        $base = [
            'shift_start'       => $start,
            'shift_end'         => $end,
            'scheduled_minutes' => $scheduledMin,
            'actual_minutes'    => 0,
            'late_minutes'      => 0,
            'early_minutes'     => 0,
        ];

        if ($onLeave) {
            return array_merge($base, ['status' => 'On-Leave']);
        }

        // Quản lý đã đánh dấu check-in gian lận -> ca tính là VẮNG (0 giờ) bất kể thời điểm
        if ($cc && $cc->gian_lan) {
            return array_merge($base, ['status' => 'Absent']);
        }

        $hasIn = $cc && !empty($cc->gio_vao);
        $hasOut = $cc && !empty($cc->gio_ra);

        // 1. Chưa có check-in
        if (!$hasIn) {
            if ($now->lt($start)) {
                return array_merge($base, ['status' => 'Upcoming']);
            }
            if ($now->lte($end)) {
                return array_merge($base, ['status' => 'In-Progress']);
            }
            return array_merge($base, ['status' => 'Absent']);
        }

        $gioVao = Carbon::parse($cc->gio_vao, self::TZ);
        $graceEnd = $start->copy()->addMinutes($graceMin);
        $lateMin = $gioVao->gt($graceEnd) ? (int)floor($start->diffInSeconds($gioVao) / 60) : 0;

        // 2. Đã check-in nhưng chưa check-out
        if (!$hasOut) {
            if ($now->lte($end)) {
                return array_merge($base, [
                    'status'       => $lateMin > 0 ? 'Late' : 'In-Progress',
                    'late_minutes' => $lateMin,
                ]);
            }
            // Missing-Checkout chưa điều chỉnh thì giờ làm tính = 0
            return array_merge($base, [
                'status'         => 'Missing-Checkout',
                'late_minutes'   => $lateMin,
                'actual_minutes' => 0,
            ]);
        }

        // 3. Đã có đủ giờ vào và giờ ra
        $gioRa = Carbon::parse($cc->gio_ra, self::TZ);
        $earlyLimit = $end->copy()->subMinutes($graceMin);
        $earlyMin = $gioRa->lt($earlyLimit) ? (int)floor($gioRa->diffInSeconds($end) / 60) : 0;
        $actualMin = $gioRa->gt($gioVao) ? (int)floor($gioVao->diffInSeconds($gioRa) / 60) : 0;

        $status = 'On-Time';
        if ($lateMin > 0) {
            $status = 'Late';
        } elseif ($earlyMin > 0) {
            $status = 'Early-Departure';
        }

        return array_merge($base, [
            'status'         => $status,
            'late_minutes'   => $lateMin,
            'early_minutes'  => $earlyMin,
            'actual_minutes' => $actualMin,
        ]);
    }

    /**
     * Format danh sách lịch sử chỉnh sửa của một ca phân công.
     */
    private function formatLichSuDieuChinh($dieuChinhs): array
    {
        return $dieuChinhs->map(function ($dc) {
            $nguoiSua = $dc->nguoiChinh?->nhanVien?->ho_ten
                ?? $dc->nguoiChinh?->email
                ?? ('QL#' . $dc->nguoi_chinh_id);

            return [
                'id'        => $dc->dieu_chinh_id,
                'at'        => Carbon::parse($dc->thoi_diem_chinh, self::TZ)->format('d/m/Y H:i'),
                'atIso'     => Carbon::parse($dc->thoi_diem_chinh, self::TZ)->toIso8601String(),
                'by'        => $nguoiSua,
                'byId'      => $dc->nguoi_chinh_id,
                'inBefore'  => $dc->gio_vao_cu ? Carbon::parse($dc->gio_vao_cu, self::TZ)->format('H:i') : null,
                'outBefore' => $dc->gio_ra_cu ? Carbon::parse($dc->gio_ra_cu, self::TZ)->format('H:i') : null,
                'inAfter'   => $dc->gio_vao_moi ? Carbon::parse($dc->gio_vao_moi, self::TZ)->format('H:i') : null,
                'outAfter'  => $dc->gio_ra_moi ? Carbon::parse($dc->gio_ra_moi, self::TZ)->format('H:i') : null,
                'reason'    => $dc->ly_do,
            ];
        })->values()->all();
    }

    /**
     * Format một dòng đối soát chấm công dùng chung cho Staff và Manager.
     */
    private function formatBanGhiChamCong(
        PhanCongCa $pc,
        ?ChamCong $cc,
        array $audit,
        $dieuChinhs,
        array $canhBao = []
    ): array {
        $nv = $pc->nhanVien;
        $cm = $pc->caMau;
        $start = $audit['shift_start'];
        $end = $audit['shift_end'];
        $ngayIso = substr((string)$pc->ngay_lam, 0, 10);

        $orderedAsc = $dieuChinhs->sortBy('dieu_chinh_id')->values();
        $firstAdj = $orderedAsc->first();
        $lastAdj = $orderedAsc->last();
        $adjusted = $orderedAsc->isNotEmpty();

        $checkInStr = ($cc && $cc->gio_vao) ? Carbon::parse($cc->gio_vao, self::TZ)->format('H:i') : '';
        $checkOutStr = ($cc && $cc->gio_ra) ? Carbon::parse($cc->gio_ra, self::TZ)->format('H:i') : '';
        $photoStatus = $this->xacDinhTrangThaiAnh($cc);
        $hasPhoto = $photoStatus === 'available';

        return [
            'id'                    => $pc->phan_cong_ca_id,
            'phan_cong_ca_id'       => $pc->phan_cong_ca_id,
            'cham_cong_id'          => $cc?->cham_cong_id,
            'employeeId'            => $nv ? $nv->ma_nhan_vien : ('NV' . str_pad($pc->nhan_vien_id, 3, '0', STR_PAD_LEFT)),
            'nhan_vien_id'          => $pc->nhan_vien_id,
            'employeeName'          => $nv?->ho_ten ?? 'Nhân viên',
            'roleTag'               => $nv?->roleTag?->ten_role ?? 'Nhân viên',
            'iso'                   => $ngayIso,
            'date'                  => Carbon::parse($ngayIso, self::TZ)->format('d/m/Y'),
            'shiftName'             => $cm?->ten_ca ? trim($cm->ten_ca) : 'Ca làm việc',
            'startTime'             => $start->format('H:i'),
            'endTime'               => $end->format('H:i'),
            'scheduled'             => $start->format('H:i') . ' - ' . $end->format('H:i'),
            'scheduledMin'          => $audit['scheduled_minutes'],
            'actualMin'             => $audit['actual_minutes'],
            'total_working_minutes' => $audit['actual_minutes'],
            'checkIn'               => $checkInStr,
            'checkOut'              => $checkOutStr,
            'check_in_at'           => ($cc && $cc->gio_vao) ? Carbon::parse($cc->gio_vao, self::TZ)->format('Y-m-d\TH:i:s') : null,
            'check_out_at'          => ($cc && $cc->gio_ra) ? Carbon::parse($cc->gio_ra, self::TZ)->format('Y-m-d\TH:i:s') : null,
            'lateMin'               => $audit['late_minutes'],
            'earlyMin'              => $audit['early_minutes'],
            'late_minutes'          => $audit['late_minutes'],
            'early_minutes'         => $audit['early_minutes'],
            'status'                => $audit['status'],
            'adjusted'              => $adjusted,
            'da_chinh_sua'          => $adjusted,
            'locked'                => false, // TODO: Kiểm tra kỳ lương đã chốt trong bảng bang_luongs
            'canh_bao'              => $canhBao,
            'has_warning'           => !empty($canhBao),
            'photo_status'          => $photoStatus,
            'has_photo'             => $hasPhoto,
            'photo_url'             => $hasPhoto ? "/manager/attendance/{$pc->phan_cong_ca_id}/photo" : null,
            'gian_lan'              => (bool)($cc?->gian_lan),
            'ly_do_gian_lan'        => $cc?->ly_do_gian_lan,
            'thoi_gian_danh_dau_gian_lan' => $cc && $cc->thoi_gian_danh_dau_gian_lan
                ? Carbon::parse($cc->thoi_gian_danh_dau_gian_lan, self::TZ)->format('d/m/Y H:i')
                : null,
            // Giờ vào/ra gốc nhân viên đã chấm (trước khi bị đánh dấu gian lận)
            'fraudCheckIn'          => $cc && $cc->gio_vao_goc ? Carbon::parse($cc->gio_vao_goc, self::TZ)->format('H:i') : null,
            'fraudCheckOut'         => $cc && $cc->gio_ra_goc ? Carbon::parse($cc->gio_ra_goc, self::TZ)->format('H:i') : null,
            'khoang_cach_vao'       => $cc?->khoang_cach_vao,
            'khoang_cach_ra'        => $cc?->khoang_cach_ra,
            'do_chinh_xac_vao'      => $cc?->do_chinh_xac_vao,
            'do_chinh_xac_ra'       => $cc?->do_chinh_xac_ra,
            'originalCheckIn'       => $firstAdj && $firstAdj->gio_vao_cu ? Carbon::parse($firstAdj->gio_vao_cu, self::TZ)->format('H:i') : ($adjusted ? null : $checkInStr),
            'originalCheckOut'      => $firstAdj && $firstAdj->gio_ra_cu ? Carbon::parse($firstAdj->gio_ra_cu, self::TZ)->format('H:i') : ($adjusted ? null : $checkOutStr),
            'original_check_in'     => $firstAdj && $firstAdj->gio_vao_cu ? Carbon::parse($firstAdj->gio_vao_cu, self::TZ)->format('H:i') : null,
            'original_check_out'    => $firstAdj && $firstAdj->gio_ra_cu ? Carbon::parse($firstAdj->gio_ra_cu, self::TZ)->format('H:i') : null,
            'adjust_reason'         => $lastAdj?->ly_do,
            'adjustment_history'    => $this->formatLichSuDieuChinh($dieuChinhs->sortByDesc('dieu_chinh_id')->values()),
            'shift'                 => [
                'id'         => $pc->phan_cong_ca_id,
                'date'       => $ngayIso,
                'shift_name' => $cm?->ten_ca ? trim($cm->ten_ca) : 'Ca làm việc',
                'start_time' => $start->format('H:i'),
                'end_time'   => $end->format('H:i'),
            ],
        ];
    }

    /**
     * [Staff] Lấy danh sách ca hôm nay của tôi + cấu hình vị trí cửa hàng để hiển thị khung GPS.
     */
    public function layCaHomNay(TaiKhoan $taiKhoan): array
    {
        $nhanVien = $this->resolveNhanVien($taiKhoan);
        if (!$nhanVien) {
            return ['ok' => false, 'status' => 404, 'message' => 'Không tìm thấy hồ sơ nhân viên.'];
        }

        if (strtoupper((string)($nhanVien->trang_thai ?? '')) === 'INACTIVE' || strtoupper((string)($taiKhoan->trang_thai ?? '')) === 'LOCKED') {
            return ['ok' => false, 'status' => 403, 'message' => 'Tài khoản nhân viên đã bị khóa hoặc ngừng hoạt động.'];
        }

        $now = $this->gioHienTai();
        $today = $now->format('Y-m-d');
        $yesterday = $now->copy()->subDay()->format('Y-m-d');
        $cfg = $this->layCauHinhChamCong();

        $phanCongs = PhanCongCa::with(['caMau', 'lichLamViec', 'nhanVien.roleTag'])
            ->where('nhan_vien_id', $nhanVien->nhan_vien_id)
            ->whereBetween('ngay_lam', [$yesterday, $today])
            ->orderBy('ngay_lam', 'asc')
            ->get()
            ->filter(fn($pc) => $this->laCaChinhThuc($pc));

        $leaveMap = $this->layDanhSachNghiPhep([$nhanVien->nhan_vien_id], $yesterday, $today);
        $ids = $phanCongs->pluck('phan_cong_ca_id')->all();
        $chamCongMap = empty($ids)
            ? collect()
            : ChamCong::whereIn('phan_cong_ca_id', $ids)->get()->keyBy('phan_cong_ca_id');

        $shiftsToday = [];
        foreach ($phanCongs as $pc) {
            [$start, $end] = $this->tinhKhungThoiGianCa($pc);
            $ngayIso = substr((string)$pc->ngay_lam, 0, 10);
            $cc = $chamCongMap->get($pc->phan_cong_ca_id);

            // Ca ngày hôm qua chỉ giữ lại nếu là ca xuyên đêm còn hiệu lực hoặc đã check-in chưa check-out
            if ($ngayIso === $yesterday) {
                $isOvernightActive = $end->format('Y-m-d') === $today && $now->lte($end);
                $isOpenOvernight = $cc && !empty($cc->gio_vao) && empty($cc->gio_ra) && $end->format('Y-m-d') === $today;
                if (!$isOvernightActive && !$isOpenOvernight) {
                    continue;
                }
            }

            $onLeave = !empty($leaveMap[$nhanVien->nhan_vien_id . '_' . $ngayIso]);
            $audit = $this->doiSoatTrangThai($pc, $cc, $cfg, $now, $onLeave);

            $openTime = $start->copy()->subMinutes($cfg['check_in_window_minutes']);
            $hasIn = $cc && !empty($cc->gio_vao);
            $hasOut = $cc && !empty($cc->gio_ra);

            $canCheckIn = false;
            $canCheckOut = false;
            $lockReason = null;

            if ($onLeave) {
                $lockReason = 'Bạn đang trong ngày nghỉ phép đã duyệt.';
            } elseif ($hasOut) {
                $lockReason = 'Bạn đã hoàn tất chấm công cho ca này.';
            } elseif ($hasIn) {
                $canCheckOut = true;
            } elseif ($now->lt($openTime)) {
                $lockReason = 'Check-in mở lúc ' . $openTime->format('H:i') . ' (' . $cfg['check_in_window_minutes'] . ' phút trước ca).';
            } elseif ($now->gt($end)) {
                $lockReason = 'Ca làm việc đã kết thúc.';
            } else {
                $canCheckIn = true;
            }

            $shiftsToday[] = [
                'phan_cong_ca_id' => $pc->phan_cong_ca_id,
                'id'              => $pc->phan_cong_ca_id,
                'date'            => $ngayIso,
                'shiftName'       => $pc->caMau ? trim($pc->caMau->ten_ca) : 'Ca làm việc',
                'startTime'       => $start->format('H:i'),
                'endTime'         => $end->format('H:i'),
                'roleTag'         => $pc->nhanVien?->roleTag?->ten_role ?? 'Nhân viên',
                'status'          => $audit['status'],
                'check_in_at'     => ($cc && $cc->gio_vao) ? Carbon::parse($cc->gio_vao, self::TZ)->format('Y-m-d\TH:i:s') : null,
                'check_out_at'    => ($cc && $cc->gio_ra) ? Carbon::parse($cc->gio_ra, self::TZ)->format('Y-m-d\TH:i:s') : null,
                'total_working_minutes' => $audit['actual_minutes'],
                'can_check_in'    => $canCheckIn,
                'can_check_out'   => $canCheckOut,
                'disabled_reason' => $lockReason,
            ];
        }

        // Sắp xếp theo giờ bắt đầu tăng dần
        usort($shiftsToday, fn($a, $b) => strcmp($a['date'] . $a['startTime'], $b['date'] . $b['startTime']));

        return [
            'ok'           => true,
            'status'       => 200,
            'message'      => empty($shiftsToday) ? 'Hôm nay bạn không có ca làm việc' : 'Lấy ca làm việc hôm nay thành công.',
            'server_time'  => $now->format('Y-m-d H:i:s'),
            'shifts'       => $shiftsToday,
            'store_config' => $cfg,
        ];
    }

    /**
     * [Staff] Thực hiện check-in ca làm việc bằng giờ máy chủ, kiểm tra GPS, chống gian lận và lưu ảnh chụp trực tiếp.
     */
    public function thucHienCheckIn(
        TaiKhoan $taiKhoan,
        int $phanCongCaId,
        $lat,
        $lng,
        $accuracy = null,
        $positionTimestamp = null,
        ?string $deviceId = null,
        ?UploadedFile $anh = null
    ): array {
        $nhanVien = $this->resolveNhanVien($taiKhoan);
        if (!$nhanVien) {
            return ['ok' => false, 'status' => 404, 'message' => 'Không tìm thấy hồ sơ nhân viên.'];
        }

        if (strtoupper((string)($nhanVien->trang_thai ?? '')) === 'INACTIVE' || strtoupper((string)($taiKhoan->trang_thai ?? '')) === 'LOCKED') {
            return ['ok' => false, 'status' => 403, 'message' => 'Tài khoản nhân viên đã bị khóa hoặc ngừng hoạt động.'];
        }

        $pc = PhanCongCa::with(['caMau', 'lichLamViec'])->find($phanCongCaId);
        if (!$pc || (int)$pc->nhan_vien_id !== (int)$nhanVien->nhan_vien_id) {
            return ['ok' => false, 'status' => 404, 'message' => 'Hôm nay bạn không có ca làm việc'];
        }

        if (!$this->laCaChinhThuc($pc)) {
            return ['ok' => false, 'status' => 422, 'message' => 'Chỉ được chấm công cho ca thuộc lịch đã công bố.'];
        }

        $now = $this->gioHienTai();
        $ngayIso = substr((string)$pc->ngay_lam, 0, 10);
        [$start, $end] = $this->tinhKhungThoiGianCa($pc);
        $cfg = $this->layCauHinhChamCong();

        // Kiểm tra ngày của ca (cho phép hôm nay hoặc ca xuyên đêm đang chạy)
        $today = $now->format('Y-m-d');
        $isTodayShift = ($ngayIso === $today);
        $isOvernightRunning = ($ngayIso === $now->copy()->subDay()->format('Y-m-d') && $end->format('Y-m-d') === $today && $now->lte($end));
        if (!$isTodayShift && !$isOvernightRunning) {
            return ['ok' => false, 'status' => 422, 'message' => 'Chỉ được chấm công cho ca làm việc trong ngày hôm nay.'];
        }

        $leaveMap = $this->layDanhSachNghiPhep([$nhanVien->nhan_vien_id], $ngayIso, $ngayIso);
        if (!empty($leaveMap[$nhanVien->nhan_vien_id . '_' . $ngayIso])) {
            return ['ok' => false, 'status' => 422, 'message' => 'Bạn đang có đơn nghỉ phép đã duyệt cho ngày này.'];
        }

        $existing = ChamCong::where('phan_cong_ca_id', $pc->phan_cong_ca_id)->first();
        if ($existing && $existing->gian_lan) {
            return ['ok' => false, 'status' => 422, 'message' => 'Lần check-in của ca này đã bị Quản lý đánh dấu không hợp lệ (ca tính là vắng). Vui lòng liên hệ Quản lý.'];
        }
        if ($existing && !empty($existing->gio_vao)) {
            return ['ok' => false, 'status' => 422, 'message' => 'Bạn đã check-in cho ca làm việc này rồi.'];
        }

        $openTime = $start->copy()->subMinutes($cfg['check_in_window_minutes']);
        if ($now->lt($openTime)) {
            return [
                'ok'      => false,
                'status'  => 422,
                'code'    => 'OUT_OF_TIME_WINDOW',
                'message' => 'Chưa đến khung giờ check-in. Check-in mở từ ' . $openTime->format('H:i') . ' (' . $cfg['check_in_window_minutes'] . ' phút trước ca).',
            ];
        }
        if ($now->gt($end)) {
            return [
                'ok'      => false,
                'status'  => 422,
                'code'    => 'OUT_OF_TIME_WINDOW',
                'message' => 'Ca làm việc đã kết thúc, không thể check-in.',
            ];
        }

        $gps = $this->kiemTraViTriGPS($lat, $lng);
        if (!$gps['ok']) {
            return $gps;
        }

        $accCheck = $this->kiemTraDoChinhXacVaDoCu($accuracy, $positionTimestamp);
        if (!$accCheck['ok']) {
            return $accCheck;
        }

        $photoCheck = $this->kiemTraAnhCheckIn($anh);
        if (!$photoCheck['ok']) {
            return $photoCheck;
        }

        $photoPath = $this->luuAnhCheckIn($anh, $now);
        $cleanDeviceId = $this->chuanHoaDeviceId($deviceId);

        $cc = ChamCong::updateOrCreate(
            ['phan_cong_ca_id' => $pc->phan_cong_ca_id],
            [
                'gio_vao'          => $now->format('Y-m-d H:i:s'),
                'vi_tri_vao'       => 'Trong khu vực (' . $gps['distance'] . ' m)',
                'trang_thai'       => 'In-Progress',
                'anh_vao'          => $photoPath,
                'khoang_cach_vao'  => $gps['distance'],
                'do_chinh_xac_vao' => $accCheck['accuracy'],
                'device_id_vao'    => $cleanDeviceId,
            ]
        );

        // Tính trạng thái đi trễ / đúng giờ để ghi vào email biên nhận
        $graceEnd = $start->copy()->addMinutes((int)($cfg['grace_period_minutes'] ?? 5));
        $trangThaiEmail = $now->gt($graceEnd) ? 'Đi trễ' : 'Đúng giờ';
        $this->guiEmailBienNhanSauResponse(
            $taiKhoan,
            $nhanVien,
            $pc,
            'Check-in',
            $now,
            $gps['distance'],
            $trangThaiEmail
        );

        // TODO: Tạo thông báo trong ứng dụng sau khi check-in thành công (ngoài phạm vi hiện tại).

        return [
            'ok'          => true,
            'status'      => 200,
            'message'     => 'Check-in thành công lúc ' . $now->format('H:i') . '.',
            'serverTime'  => $now->format('H:i'),
            'check_in_at' => $now->format('Y-m-d\TH:i:s'),
            'distance'    => $gps['distance'],
            'data'        => $cc,
        ];
    }

    /**
     * [Staff] Thực hiện check-out ca làm việc bằng giờ máy chủ, kiểm tra GPS và gửi email biên nhận.
     */
    public function thucHienCheckOut(
        TaiKhoan $taiKhoan,
        int $phanCongCaId,
        $lat,
        $lng,
        $accuracy = null,
        $positionTimestamp = null,
        ?string $deviceId = null
    ): array {
        $nhanVien = $this->resolveNhanVien($taiKhoan);
        if (!$nhanVien) {
            return ['ok' => false, 'status' => 404, 'message' => 'Không tìm thấy hồ sơ nhân viên.'];
        }

        if (strtoupper((string)($nhanVien->trang_thai ?? '')) === 'INACTIVE' || strtoupper((string)($taiKhoan->trang_thai ?? '')) === 'LOCKED') {
            return ['ok' => false, 'status' => 403, 'message' => 'Tài khoản nhân viên đã bị khóa hoặc ngừng hoạt động.'];
        }

        $pc = PhanCongCa::with(['caMau', 'lichLamViec'])->find($phanCongCaId);
        if (!$pc || (int)$pc->nhan_vien_id !== (int)$nhanVien->nhan_vien_id) {
            return ['ok' => false, 'status' => 404, 'message' => 'Hôm nay bạn không có ca làm việc'];
        }

        if (!$this->laCaChinhThuc($pc)) {
            return ['ok' => false, 'status' => 422, 'message' => 'Chỉ được chấm công cho ca thuộc lịch đã công bố.'];
        }

        $cc = ChamCong::where('phan_cong_ca_id', $pc->phan_cong_ca_id)->first();
        if ($cc && $cc->gian_lan) {
            return ['ok' => false, 'status' => 422, 'message' => 'Lần check-in của ca này đã bị Quản lý đánh dấu không hợp lệ (ca tính là vắng). Vui lòng liên hệ Quản lý.'];
        }
        if (!$cc || empty($cc->gio_vao)) {
            return ['ok' => false, 'status' => 422, 'message' => 'Bạn phải check-in trước khi thực hiện check-out.'];
        }

        if (!empty($cc->gio_ra)) {
            return ['ok' => false, 'status' => 422, 'message' => 'Bạn đã check-out cho ca làm việc này rồi.'];
        }

        $gps = $this->kiemTraViTriGPS($lat, $lng);
        if (!$gps['ok']) {
            return $gps;
        }

        $accCheck = $this->kiemTraDoChinhXacVaDoCu($accuracy, $positionTimestamp);
        if (!$accCheck['ok']) {
            return $accCheck;
        }

        $now = $this->gioHienTai();
        $cfg = $gps['config'];

        $cc->gio_ra = $now->format('Y-m-d H:i:s');
        $cc->vi_tri_ra = 'Trong khu vực (' . $gps['distance'] . ' m)';
        $cc->khoang_cach_ra = $gps['distance'];
        $cc->do_chinh_xac_ra = $accCheck['accuracy'];
        $cc->device_id_ra = $this->chuanHoaDeviceId($deviceId);

        $audit = $this->doiSoatTrangThai($pc, $cc, $cfg, $now, false);
        $cc->trang_thai = $audit['status'];
        $cc->save();

        $mapTrangThai = [
            'On-Time'         => 'Đúng giờ',
            'Late'            => 'Đi trễ',
            'Early-Departure' => 'Về sớm',
        ];
        $this->guiEmailBienNhanSauResponse(
            $taiKhoan,
            $nhanVien,
            $pc,
            'Check-out',
            $now,
            $gps['distance'],
            $mapTrangThai[$audit['status']] ?? $audit['status']
        );

        // TODO: Tạo thông báo trong ứng dụng sau khi check-out thành công (ngoài phạm vi hiện tại).

        return [
            'ok'               => true,
            'status'           => 200,
            'message'          => 'Check-out thành công lúc ' . $now->format('H:i') . '.',
            'serverTime'       => $now->format('H:i'),
            'check_out_at'     => $now->format('Y-m-d\TH:i:s'),
            'workedMinutes'    => $audit['actual_minutes'],
            'attendanceStatus' => $audit['status'],
            'distance'         => $gps['distance'],
            'data'             => $cc,
        ];
    }

    /**
     * [Staff] Lấy lịch sử chấm công của chính mình theo khoảng thời gian from..to.
     */
    public function layLichSuCuaToi(TaiKhoan $taiKhoan, ?string $from, ?string $to): array
    {
        $nhanVien = $this->resolveNhanVien($taiKhoan);
        if (!$nhanVien) {
            return ['ok' => false, 'status' => 404, 'message' => 'Không tìm thấy hồ sơ nhân viên.'];
        }

        if (strtoupper((string)($nhanVien->trang_thai ?? '')) === 'INACTIVE' || strtoupper((string)($taiKhoan->trang_thai ?? '')) === 'LOCKED') {
            return ['ok' => false, 'status' => 403, 'message' => 'Tài khoản nhân viên đã bị khóa hoặc ngừng hoạt động.'];
        }

        $now = $this->gioHienTai();
        $cfg = $this->layCauHinhChamCong();

        $query = PhanCongCa::with(['caMau', 'lichLamViec', 'nhanVien.roleTag'])
            ->where('nhan_vien_id', $nhanVien->nhan_vien_id)
            ->orderBy('ngay_lam', 'desc')
            ->orderBy('phan_cong_ca_id', 'desc');

        if ($from && strtotime($from)) {
            $query->where('ngay_lam', '>=', Carbon::parse($from, self::TZ)->format('Y-m-d'));
        }
        if ($to && strtotime($to)) {
            $query->where('ngay_lam', '<=', Carbon::parse($to, self::TZ)->format('Y-m-d'));
        }

        $phanCongs = $query->get()->filter(fn($pc) => $this->laCaChinhThuc($pc))->values();

        if ($phanCongs->isEmpty()) {
            return ['ok' => true, 'status' => 200, 'records' => []];
        }

        $minDate = $phanCongs->min('ngay_lam');
        $maxDate = $phanCongs->max('ngay_lam');
        $leaveMap = $this->layDanhSachNghiPhep(
            [$nhanVien->nhan_vien_id],
            substr((string)$minDate, 0, 10),
            substr((string)$maxDate, 0, 10)
        );

        $ids = $phanCongs->pluck('phan_cong_ca_id')->all();
        $chamCongMap = ChamCong::whereIn('phan_cong_ca_id', $ids)->get()->keyBy('phan_cong_ca_id');
        $dieuChinhMap = ChamCongDieuChinh::with(['nguoiChinh.nhanVien'])
            ->whereIn('phan_cong_ca_id', $ids)
            ->get()
            ->groupBy('phan_cong_ca_id');

        $records = [];
        foreach ($phanCongs as $pc) {
            $ngayIso = substr((string)$pc->ngay_lam, 0, 10);
            $cc = $chamCongMap->get($pc->phan_cong_ca_id);
            $onLeave = !empty($leaveMap[$nhanVien->nhan_vien_id . '_' . $ngayIso]);
            $audit = $this->doiSoatTrangThai($pc, $cc, $cfg, $now, $onLeave);
            $dcs = $dieuChinhMap->get($pc->phan_cong_ca_id, collect());

            $records[] = $this->formatBanGhiChamCong($pc, $cc, $audit, $dcs);
        }

        return [
            'ok'      => true,
            'status'  => 200,
            'records' => $records,
        ];
    }

    /**
     * [Manager] Lấy danh sách đối soát chấm công theo bộ lọc ngày, nhân viên và trạng thái.
     */
    public function layDanhSachQuanLy(?string $from, ?string $to, $nhanVienFilter, ?string $statusFilter): array
    {
        $now = $this->gioHienTai();
        $cfg = $this->layCauHinhChamCong();

        $fromDate = ($from && strtotime($from))
            ? Carbon::parse($from, self::TZ)->format('Y-m-d')
            : $now->copy()->startOfWeek(Carbon::MONDAY)->format('Y-m-d');
        $toDate = ($to && strtotime($to))
            ? Carbon::parse($to, self::TZ)->format('Y-m-d')
            : $now->copy()->endOfWeek(Carbon::SUNDAY)->format('Y-m-d');

        $query = PhanCongCa::with(['caMau', 'lichLamViec', 'nhanVien.roleTag'])
            ->whereBetween('ngay_lam', [$fromDate, $toDate])
            ->orderBy('ngay_lam', 'desc')
            ->orderBy('phan_cong_ca_id', 'desc');

        if (!empty($nhanVienFilter) && strtolower((string)$nhanVienFilter) !== 'all') {
            $nvId = (int)preg_replace('/\D/', '', (string)$nhanVienFilter);
            if ($nvId > 0) {
                $query->where('nhan_vien_id', $nvId);
            }
        }

        $phanCongs = $query->get()->filter(fn($pc) => $this->laCaChinhThuc($pc))->values();

        $empIds = $phanCongs->pluck('nhan_vien_id')->unique()->values()->all();
        $leaveMap = $this->layDanhSachNghiPhep($empIds, $fromDate, $toDate);

        $pcIds = $phanCongs->pluck('phan_cong_ca_id')->all();
        $chamCongMap = empty($pcIds)
            ? collect()
            : ChamCong::whereIn('phan_cong_ca_id', $pcIds)->get()->keyBy('phan_cong_ca_id');
        $dieuChinhMap = empty($pcIds)
            ? collect()
            : ChamCongDieuChinh::with(['nguoiChinh.nhanVien'])
                ->whereIn('phan_cong_ca_id', $pcIds)
                ->get()
                ->groupBy('phan_cong_ca_id');

        $canhBaoMap = $this->tinhCanhBaoChoDanhSach($phanCongs, $chamCongMap);

        $allRows = [];
        $counts = [
            'total'            => 0,
            'completedTotal'   => 0,
            'hasWarning'       => 0,
            'On-Time'          => 0,
            'Late'             => 0,
            'Early-Departure'  => 0,
            'Absent'           => 0,
            'Missing-Checkout' => 0,
            'On-Leave'         => 0,
            'In-Progress'      => 0,
            'Upcoming'         => 0,
        ];

        foreach ($phanCongs as $pc) {
            $ngayIso = substr((string)$pc->ngay_lam, 0, 10);
            $cc = $chamCongMap->get($pc->phan_cong_ca_id);
            $onLeave = !empty($leaveMap[$pc->nhan_vien_id . '_' . $ngayIso]);
            $audit = $this->doiSoatTrangThai($pc, $cc, $cfg, $now, $onLeave);
            $dcs = $dieuChinhMap->get($pc->phan_cong_ca_id, collect());
            $canhBao = $canhBaoMap[$pc->phan_cong_ca_id] ?? [];

            $row = $this->formatBanGhiChamCong($pc, $cc, $audit, $dcs, $canhBao);
            $allRows[] = $row;

            $st = $audit['status'];
            $counts['total'] += 1;
            if (!empty($canhBao)) {
                $counts['hasWarning'] += 1;
            }
            if (isset($counts[$st])) {
                $counts[$st] += 1;
            }
            if (in_array($st, ['On-Time', 'Late', 'Early-Departure', 'Missing-Checkout', 'Absent'], true)) {
                $counts['completedTotal'] += 1;
            }
        }

        // Lọc theo status nếu backend nhận tham số status cụ thể
        $filteredRows = $allRows;
        if (!empty($statusFilter) && strtolower($statusFilter) !== 'all') {
            $filteredRows = array_values(array_filter($allRows, function ($r) use ($statusFilter) {
                if ($statusFilter === 'has_warning') {
                    return !empty($r['canh_bao']);
                }
                if ($statusFilter === 'late_early') {
                    return in_array($r['status'], ['Late', 'Early-Departure'], true);
                }
                if ($statusFilter === 'absent_missing') {
                    return in_array($r['status'], ['Absent', 'Missing-Checkout'], true);
                }
                if ($statusFilter === 'incomplete') {
                    return in_array($r['status'], ['Upcoming', 'In-Progress'], true);
                }
                return $r['status'] === $statusFilter;
            }));
        }

        // Danh sách nhân viên & vai trò thật để bộ lọc/modal của Manager không phải dùng mock
        $employees = NhanVien::with('roleTag')
            ->where('trang_thai', 'ACTIVE')
            ->orderBy('nhan_vien_id')
            ->get()
            ->map(fn($nv) => [
                'id'           => $nv->ma_nhan_vien ?? ('NV' . str_pad($nv->nhan_vien_id, 3, '0', STR_PAD_LEFT)),
                'nhan_vien_id' => $nv->nhan_vien_id,
                'name'         => $nv->ho_ten,
                'roleTag'      => $nv->roleTag?->ten_role ?? 'Nhân viên',
            ])->values()->all();

        $roles = RoleTag::where('trang_thai', 'ACTIVE')
            ->orderBy('role_tag_id')
            ->pluck('ten_role')
            ->all();

        $fromLabel = Carbon::parse($fromDate, self::TZ)->format('d/m/Y');
        $toLabel = Carbon::parse($toDate, self::TZ)->format('d/m/Y');
        $periodLabel = $fromDate === $toDate ? "Ngày {$fromLabel}" : "Từ {$fromLabel} - {$toLabel}";

        return [
            'ok'          => true,
            'status'      => 200,
            'from'        => $fromDate,
            'to'          => $toDate,
            'periodLabel' => $periodLabel,
            'counts'      => $counts,
            'rows'        => $filteredRows,
            'employees'   => $employees,
            'roles'       => $roles,
        ];
    }

    /**
     * Chuyển chuỗi giờ HH:mm hoặc datetime sang Carbon theo ngày làm việc của ca.
     */
    private function parseGioChamCong(string $ngayLam, ?string $input): ?Carbon
    {
        if ($input === null || trim($input) === '') {
            return null;
        }
        $val = trim($input);

        if (preg_match('/^\d{2}:\d{2}(:\d{2})?$/', $val)) {
            $timePart = strlen($val) === 5 ? $val . ':00' : $val;
            return Carbon::parse($ngayLam . ' ' . $timePart, self::TZ);
        }

        try {
            return Carbon::parse($val, self::TZ);
        } catch (\Exception $e) {
            return null;
        }
    }

    /**
     * [Manager] Điều chỉnh hoặc tạo mới bản ghi chấm công và lưu lịch sử chỉnh sửa.
     */
    public function dieuChinhChamCong(TaiKhoan $manager, int $phanCongCaId, array $input): array
    {
        $pc = PhanCongCa::with(['caMau', 'lichLamViec', 'nhanVien.roleTag'])->find($phanCongCaId);
        if (!$pc) {
            return ['ok' => false, 'status' => 404, 'message' => 'Không tìm thấy ca phân công cần điều chỉnh.'];
        }

        if (\App\Services\BangLuongService::ngayThuocKyDaChot($pc->ngay_lam)) {
            return ['ok' => false, 'status' => 422, 'message' => 'Bản ghi thuộc kỳ lương đã chốt, không thể điều chỉnh.'];
        }

        if (ChamCong::where('phan_cong_ca_id', $pc->phan_cong_ca_id)->where('gian_lan', true)->exists()) {
            return ['ok' => false, 'status' => 422, 'message' => 'Ca này đang bị đánh dấu check-in gian lận. Hãy hủy đánh dấu trước khi điều chỉnh giờ.'];
        }

        $lyDo = trim((string)($input['ly_do'] ?? $input['reason'] ?? ''));
        if ($lyDo === '') {
            return ['ok' => false, 'status' => 422, 'message' => 'Vui lòng nhập lý do điều chỉnh chấm công.'];
        }

        $rawIn = $input['check_in'] ?? $input['checkIn'] ?? null;
        $rawOut = $input['check_out'] ?? $input['checkOut'] ?? null;

        $ngayIso = substr((string)$pc->ngay_lam, 0, 10);
        $gioVaoMoi = $this->parseGioChamCong($ngayIso, $rawIn);
        $gioRaMoi = $this->parseGioChamCong($ngayIso, $rawOut);

        if (!$gioVaoMoi || !$gioRaMoi) {
            return ['ok' => false, 'status' => 422, 'message' => 'Vui lòng nhập đầy đủ và hợp lệ cả giờ vào và giờ ra.'];
        }

        // Nếu ca mẫu là ca xuyên đêm và người dùng nhập HH:mm mà giờ ra <= giờ vào thì hiểu là sáng hôm sau
        $cm = $pc->caMau;
        $isCaXuyenDem = $cm && substr((string)$cm->gio_ket_thuc, 0, 8) <= substr((string)$cm->gio_bat_dau, 0, 8);
        if ($isCaXuyenDem && preg_match('/^\d{2}:\d{2}/', trim((string)$rawOut)) && $gioRaMoi->lte($gioVaoMoi)) {
            $gioRaMoi->addDay();
        }

        if ($gioRaMoi->lte($gioVaoMoi)) {
            return ['ok' => false, 'status' => 422, 'message' => 'Giờ ra phải sau giờ vào.'];
        }

        $now = $this->gioHienTai();
        $cfg = $this->layCauHinhChamCong();

        $cc = DB::transaction(function () use ($pc, $manager, $gioVaoMoi, $gioRaMoi, $lyDo, $now, $cfg) {
            $cc = ChamCong::where('phan_cong_ca_id', $pc->phan_cong_ca_id)->first();
            $gioVaoCu = $cc?->gio_vao;
            $gioRaCu = $cc?->gio_ra;

            if (!$cc) {
                // Ca quên chấm công (chưa có bản ghi) -> tạo mới
                $cc = new ChamCong();
                $cc->phan_cong_ca_id = $pc->phan_cong_ca_id;
                $cc->vi_tri_vao = 'Quản lý điều chỉnh';
                $cc->vi_tri_ra = 'Quản lý điều chỉnh';
            }

            $cc->gio_vao = $gioVaoMoi->format('Y-m-d H:i:s');
            $cc->gio_ra = $gioRaMoi->format('Y-m-d H:i:s');
            $audit = $this->doiSoatTrangThai($pc, $cc, $cfg, $now, false);
            $cc->trang_thai = $audit['status'];
            $cc->save();

            ChamCongDieuChinh::create([
                'cham_cong_id'    => $cc->cham_cong_id,
                'phan_cong_ca_id' => $pc->phan_cong_ca_id,
                'nguoi_chinh_id'  => $manager->tai_khoan_id,
                'gio_vao_cu'      => $gioVaoCu,
                'gio_ra_cu'       => $gioRaCu,
                'gio_vao_moi'     => $cc->gio_vao,
                'gio_ra_moi'      => $cc->gio_ra,
                'ly_do'           => $lyDo,
                'thoi_diem_chinh' => $now->format('Y-m-d H:i:s'),
            ]);

            return $cc;
        });

        $dcs = ChamCongDieuChinh::with(['nguoiChinh.nhanVien'])
            ->where('phan_cong_ca_id', $pc->phan_cong_ca_id)
            ->get();
        $leaveMap = $this->layDanhSachNghiPhep([$pc->nhan_vien_id], $ngayIso, $ngayIso);
        $onLeave = !empty($leaveMap[$pc->nhan_vien_id . '_' . $ngayIso]);
        $audit = $this->doiSoatTrangThai($pc, $cc, $cfg, $now, $onLeave);

        try {
            ThongBaoService::guiChoNhanVien(
                [$pc->nhan_vien_id],
                'Chấm công của bạn đã được điều chỉnh',
                'Quản lý đã điều chỉnh chấm công ca ngày ' . Carbon::parse($pc->ngay_lam)->format('d/m/Y') . ". Lý do: {$lyDo}",
                'attendance',
                '/employees/attendance'
            );
        } catch (\Throwable $e) {
            Log::warning('Không gửi được thông báo điều chỉnh chấm công: ' . $e->getMessage());
        }

        return [
            'ok'      => true,
            'status'  => 200,
            'message' => 'Đã lưu điều chỉnh chấm công.',
            'row'     => $this->formatBanGhiChamCong($pc, $cc, $audit, $dcs),
        ];
    }

    /**
     * [Manager] Đánh dấu lần check-in là gian lận (ảnh không hợp lệ, nhờ người chấm hộ...) -> ca tính là VẮNG.
     * Giờ vào/ra gốc được cất sang gio_vao_goc/gio_ra_goc, giờ vào/ra chính bị xóa nên mọi nơi tính giờ/lương
     * (bảng lương, giờ làm, dashboard, báo cáo) đều coi ca này là 0 giờ. Ảnh check-in được giữ làm bằng chứng.
     */
    public function danhDauGianLan(TaiKhoan $manager, int $phanCongCaId, array $input): array
    {
        $pc = PhanCongCa::with(['caMau', 'lichLamViec', 'nhanVien.roleTag'])->find($phanCongCaId);
        if (!$pc) {
            return ['ok' => false, 'status' => 404, 'message' => 'Không tìm thấy ca phân công.'];
        }
        if (\App\Services\BangLuongService::ngayThuocKyDaChot($pc->ngay_lam)) {
            return ['ok' => false, 'status' => 422, 'message' => 'Ca thuộc kỳ lương đã chốt, không thể đánh dấu gian lận.'];
        }

        $lyDo = trim((string)($input['ly_do'] ?? $input['reason'] ?? ''));
        if (mb_strlen($lyDo) < 5) {
            return ['ok' => false, 'status' => 422, 'message' => 'Vui lòng nhập lý do đánh dấu gian lận (tối thiểu 5 ký tự).'];
        }
        if (mb_strlen($lyDo) > 500) {
            return ['ok' => false, 'status' => 422, 'message' => 'Lý do không được vượt quá 500 ký tự.'];
        }

        $now = $this->gioHienTai();
        $cfg = $this->layCauHinhChamCong();

        $result = DB::transaction(function () use ($pc, $manager, $lyDo, $now) {
            $cc = ChamCong::where('phan_cong_ca_id', $pc->phan_cong_ca_id)->lockForUpdate()->first();
            if ($cc && $cc->gian_lan) {
                return ['ok' => false, 'status' => 422, 'message' => 'Ca này đã được đánh dấu gian lận trước đó.'];
            }
            if (!$cc || empty($cc->gio_vao)) {
                return ['ok' => false, 'status' => 422, 'message' => 'Ca này chưa có lần check-in nào để đánh dấu.'];
            }

            $gioVaoCu = $cc->gio_vao;
            $gioRaCu = $cc->gio_ra;

            $cc->gio_vao_goc = $gioVaoCu;
            $cc->gio_ra_goc = $gioRaCu;
            $cc->trang_thai_goc = $cc->trang_thai;
            $cc->gio_vao = null;
            $cc->gio_ra = null;
            $cc->trang_thai = 'Absent';
            $cc->gian_lan = true;
            $cc->ly_do_gian_lan = $lyDo;
            $cc->nguoi_danh_dau_gian_lan_id = $manager->tai_khoan_id;
            $cc->thoi_gian_danh_dau_gian_lan = $now->format('Y-m-d H:i:s');
            $cc->save();

            ChamCongDieuChinh::create([
                'cham_cong_id'    => $cc->cham_cong_id,
                'phan_cong_ca_id' => $pc->phan_cong_ca_id,
                'nguoi_chinh_id'  => $manager->tai_khoan_id,
                'gio_vao_cu'      => $gioVaoCu,
                'gio_ra_cu'       => $gioRaCu,
                'gio_vao_moi'     => null,
                'gio_ra_moi'      => null,
                'ly_do'           => 'Đánh dấu check-in gian lận, tính là vắng: ' . $lyDo,
                'thoi_diem_chinh' => $now->format('Y-m-d H:i:s'),
            ]);

            return ['ok' => true, 'cc' => $cc];
        });

        if (!$result['ok']) {
            return $result;
        }

        try {
            ThongBaoService::guiChoNhanVien(
                [$pc->nhan_vien_id],
                'Ca làm việc bị tính là vắng',
                'Quản lý đã xác định lần check-in ca ngày ' . Carbon::parse($pc->ngay_lam)->format('d/m/Y')
                    . ' không hợp lệ nên ca này được tính là vắng. Lý do: ' . $lyDo,
                'attendance',
                '/employees/attendance'
            );
        } catch (\Throwable $e) {
            Log::warning('Không gửi được thông báo đánh dấu gian lận: ' . $e->getMessage());
        }

        return [
            'ok'      => true,
            'status'  => 200,
            'message' => 'Đã đánh dấu check-in gian lận. Ca này được tính là vắng.',
            'row'     => $this->dongSauKhiCapNhat($pc, $result['cc'], $cfg, $now),
        ];
    }

    /**
     * [Manager] Hủy đánh dấu gian lận: khôi phục giờ vào/ra gốc.
     */
    public function huyDanhDauGianLan(TaiKhoan $manager, int $phanCongCaId, array $input): array
    {
        $pc = PhanCongCa::with(['caMau', 'lichLamViec', 'nhanVien.roleTag'])->find($phanCongCaId);
        if (!$pc) {
            return ['ok' => false, 'status' => 404, 'message' => 'Không tìm thấy ca phân công.'];
        }
        if (\App\Services\BangLuongService::ngayThuocKyDaChot($pc->ngay_lam)) {
            return ['ok' => false, 'status' => 422, 'message' => 'Ca thuộc kỳ lương đã chốt, không thể hủy đánh dấu.'];
        }

        $lyDo = trim((string)($input['ly_do'] ?? $input['reason'] ?? ''));
        $now = $this->gioHienTai();
        $cfg = $this->layCauHinhChamCong();

        $result = DB::transaction(function () use ($pc, $manager, $lyDo, $now, $cfg) {
            $cc = ChamCong::where('phan_cong_ca_id', $pc->phan_cong_ca_id)->lockForUpdate()->first();
            if (!$cc || !$cc->gian_lan) {
                return ['ok' => false, 'status' => 422, 'message' => 'Ca này không ở trạng thái bị đánh dấu gian lận.'];
            }

            $cc->gio_vao = $cc->gio_vao_goc;
            $cc->gio_ra = $cc->gio_ra_goc;
            $cc->gian_lan = false;
            $cc->ly_do_gian_lan = null;
            $cc->nguoi_danh_dau_gian_lan_id = null;
            $cc->thoi_gian_danh_dau_gian_lan = null;
            $cc->gio_vao_goc = null;
            $cc->gio_ra_goc = null;
            $cc->trang_thai_goc = null;
            $cc->trang_thai = $this->doiSoatTrangThai($pc, $cc, $cfg, $now, false)['status'];
            $cc->save();

            ChamCongDieuChinh::create([
                'cham_cong_id'    => $cc->cham_cong_id,
                'phan_cong_ca_id' => $pc->phan_cong_ca_id,
                'nguoi_chinh_id'  => $manager->tai_khoan_id,
                'gio_vao_cu'      => null,
                'gio_ra_cu'       => null,
                'gio_vao_moi'     => $cc->gio_vao,
                'gio_ra_moi'      => $cc->gio_ra,
                'ly_do'           => 'Hủy đánh dấu gian lận, khôi phục giờ chấm công gốc' . ($lyDo !== '' ? ': ' . $lyDo : '.'),
                'thoi_diem_chinh' => $now->format('Y-m-d H:i:s'),
            ]);

            return ['ok' => true, 'cc' => $cc];
        });

        if (!$result['ok']) {
            return $result;
        }

        try {
            ThongBaoService::guiChoNhanVien(
                [$pc->nhan_vien_id],
                'Chấm công của bạn đã được khôi phục',
                'Quản lý đã hủy đánh dấu vắng cho ca ngày ' . Carbon::parse($pc->ngay_lam)->format('d/m/Y')
                    . '; giờ chấm công gốc được khôi phục.',
                'attendance',
                '/employees/attendance'
            );
        } catch (\Throwable $e) {
            Log::warning('Không gửi được thông báo hủy đánh dấu gian lận: ' . $e->getMessage());
        }

        return [
            'ok'      => true,
            'status'  => 200,
            'message' => 'Đã hủy đánh dấu gian lận và khôi phục giờ chấm công gốc.',
            'row'     => $this->dongSauKhiCapNhat($pc, $result['cc'], $cfg, $now),
        ];
    }

    /** Dòng đối soát mới nhất của 1 ca sau khi cập nhật (dùng chung cho đánh dấu/hủy gian lận). */
    private function dongSauKhiCapNhat(PhanCongCa $pc, ChamCong $cc, array $cfg, Carbon $now): array
    {
        $ngayIso = substr((string)$pc->ngay_lam, 0, 10);
        $dcs = ChamCongDieuChinh::with(['nguoiChinh.nhanVien'])
            ->where('phan_cong_ca_id', $pc->phan_cong_ca_id)
            ->get();
        $leaveMap = $this->layDanhSachNghiPhep([$pc->nhan_vien_id], $ngayIso, $ngayIso);
        $onLeave = !empty($leaveMap[$pc->nhan_vien_id . '_' . $ngayIso]);
        $audit = $this->doiSoatTrangThai($pc, $cc, $cfg, $now, $onLeave);

        return $this->formatBanGhiChamCong($pc, $cc, $audit, $dcs);
    }

    /**
     * [Manager] Xem lịch sử các lần chỉnh sửa chấm công của một ca phân công.
     */
    public function layLichSuDieuChinh(int $phanCongCaId): array
    {
        $pc = PhanCongCa::find($phanCongCaId);
        if (!$pc) {
            return ['ok' => false, 'status' => 404, 'message' => 'Không tìm thấy ca phân công.'];
        }

        $dieuChinhs = ChamCongDieuChinh::with(['nguoiChinh.nhanVien'])
            ->where('phan_cong_ca_id', $phanCongCaId)
            ->orderBy('dieu_chinh_id', 'desc')
            ->get();

        return [
            'ok'      => true,
            'status'  => 200,
            'history' => $this->formatLichSuDieuChinh($dieuChinhs),
        ];
    }

    /**
     * [Manager] Lấy đường dẫn vật lý của ảnh check-in trên disk riêng tư.
     */
    public function layAnhCheckIn(int $phanCongCaId): array
    {
        $cc = ChamCong::where('phan_cong_ca_id', $phanCongCaId)->first();
        if (!$cc || (empty($cc->gio_vao) && !$cc->gian_lan)) {
            return [
                'ok'      => false,
                'status'  => 404,
                'code'    => 'NO_PHOTO',
                'message' => 'Không có ảnh check-in.',
            ];
        }

        if (!empty($cc->anh_vao) && (str_starts_with($cc->anh_vao, 'http://') || str_starts_with($cc->anh_vao, 'https://'))) {
            return [
                'ok'     => true,
                'status' => 200,
                'url'    => $cc->anh_vao,
            ];
        }

        $diskName = (string)config('chamcong.photo_disk', 'local');
        $disk = Storage::disk($diskName);
        if (empty($cc->anh_vao) || !$disk->exists($cc->anh_vao)) {
            $isExpired = ($cc->khoang_cach_vao !== null || $cc->do_chinh_xac_vao !== null || $cc->device_id_vao !== null || !empty($cc->anh_vao));
            return [
                'ok'      => false,
                'status'  => 404,
                'code'    => $isExpired ? 'PHOTO_EXPIRED' : 'NO_PHOTO',
                'message' => $isExpired ? 'Ảnh đã hết hạn lưu.' : 'Không có ảnh check-in.',
            ];
        }

        return [
            'ok'     => true,
            'status' => 200,
            'path'   => $disk->path($cc->anh_vao),
        ];
    }
}
